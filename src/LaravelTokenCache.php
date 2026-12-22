<?php

declare(strict_types=1);

namespace LHDev\PinmetoLaravel;

use Illuminate\Contracts\Cache\Repository;
use LHDev\PinMeToAPI\TokenCache;

/**
 * Keeps the access tokens in a Laravel cache store
 */
class LaravelTokenCache implements TokenCache
{
    private const PREFIX = 'pinmeto_token_v1_';

    public function __construct(private Repository $cache)
    {
    }

    public function get(string $key): ?array
    {
        $cached = $this->cache->get(self::PREFIX.$key);

        return is_array($cached) && $cached['expires'] > now()->getTimestamp() ? $cached : null;
    }

    public function set(string $key, string $token, int $expires): void
    {
        $this->cache->put(self::PREFIX.$key, ['token' => $token, 'expires' => $expires], $expires - now()->getTimestamp());
    }

    public function delete(string $key): void
    {
        $this->cache->forget(self::PREFIX.$key);
    }
}
