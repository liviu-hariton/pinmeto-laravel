<?php

declare(strict_types=1);

namespace LHDev\PinmetoLaravel;

use CURLFile;
use Illuminate\Http\Client\ConnectionException as HttpConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use LHDev\PinMeToAPI\ConnectionException;
use LHDev\PinMeToAPI\PinMeToAPI;

/**
 * The PinMeTo API client, with the HTTP client and the cache of the Laravel application. All the API methods are inherited
 * from the `liviu-hariton/pinmeto-php-api` library
 */
class Pinmeto extends PinMeToAPI
{
    /**
     * @param array $config_data The same keys as for `PinMeToAPI`. By default, the access token is kept in the default cache
     * store of the application
     */
    public function __construct(array $config_data)
    {
        if(!isset($config_data['token_cache']) && !isset($config_data['token_cache_dir'])) {
            $config_data['token_cache'] = new LaravelTokenCache(Cache::store());
        }

        parent::__construct($config_data);
    }

    /**
     * Send the request with the Laravel HTTP client, so that `Http::fake()`, the middleware and the events also work here
     */
    protected function sendRequest(string $method, string $url, array $headers, string|array|null $body = null): array
    {
        $request_headers = [];

        foreach($headers as $header) {
            [$name, $value] = explode(': ', $header, 2);
            $request_headers[$name] = $value;
        }

        // The multipart forms contain images, so they need more time
        $request = Http::withHeaders($request_headers)->withoutRedirecting()->timeout(is_array($body) ? 60 : 20);
        $options = [];

        if(is_string($body)) {
            $request->withBody($body, $request_headers['Content-Type']);
        } elseif(is_array($body)) {
            $request->asMultipart();

            foreach($body as $name => $value) {
                if($value instanceof CURLFile) {
                    $request->attach($name, file_get_contents($value->getFilename()), $value->getPostFilename(), ['Content-Type' => $value->getMimeType()]);
                } else {
                    $options['multipart'][] = ['name' => $name, 'contents' => (string)$value];
                }
            }
        }

        try {
            $response = $request->send($method, $url, $options);
        } catch(HttpConnectionException $e) {
            throw new ConnectionException($e->getMessage(), 0, $e);
        }

        return [
            'status' => $response->status(),
            'headers' => array_map(
                static fn(array $values): string => implode(', ', $values),
                array_change_key_case($response->headers())
            ),
            'body' => $response->body(),
        ];
    }
}
