<?php

namespace LHDev\PinmetoLaravel\Tests;

use Exception;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LHDev\PinmetoLaravel\ApiException;
use LHDev\PinmetoLaravel\Pinmeto;
use LHDev\PinmetoLaravel\PinMeToServiceProvider;
use Orchestra\Testbench\TestCase;

class PinmetoTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [PinMeToServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('pinmeto.app_id', 'app');
        $app['config']->set('pinmeto.app_secret', 'secret');
        $app['config']->set('pinmeto.account_id', 'account');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(function(Request $request) {
            if(str_ends_with($request->url(), '/oauth/token')) {
                $app_id = explode(':', base64_decode(substr($request->header('Authorization')[0], 6)))[0];

                return $app_id === 'bad-app'
                    ? Http::response('{"error":"invalid_client"}', 400)
                    : Http::response(['access_token' => 'token-'.$app_id, 'expires_in' => $app_id === 'short-app' ? 30 : 3600]);
            }

            return str_ends_with($request->url(), '/missing') ? Http::response('{"error":"not found"}', 404) : Http::response('{"ok":true}');
        });
    }

    private function client(array $config = []): Pinmeto
    {
        foreach($config as $key => $value) {
            config(['pinmeto.'.$key => $value]);
        }

        return $this->app->make(Pinmeto::class);
    }

    private function lastRequest(): Request
    {
        return Http::recorded()->last()[0];
    }

    public function testTokenRequestIsFormEncoded(): void
    {
        $this->client();

        Http::assertSentCount(1);
        $request = $this->lastRequest();

        $this->assertSame('POST https://api.test.pinmeto.com/oauth/token', $request->method().' '.$request->url());
        $this->assertSame(['application/x-www-form-urlencoded'], $request->header('Content-Type'));
        $this->assertSame(['Basic '.base64_encode('app:secret')], $request->header('Authorization'));
        $this->assertSame('grant_type=client_credentials', $request->body());
    }

    public function testEveryMethodCallsTheExpectedUrl(): void
    {
        $api = $this->client();
        $dates = ['2024-01-01', '2024-03-31'];
        $query = '?from=2024-01-01&to=2024-03-31';

        $calls = [
            ['GET', '/v2/account/locations', fn() => $api->getLocations()],
            ['GET', '/v2/account/locations?pagesize=2', fn() => $api->getLocations(['pagesize' => 2])],
            ['GET', '/v2/account/locations/8', fn() => $api->getLocation('8')],
            ['POST', '/v2/account/locations/', fn() => $api->createLocation(['name' => 'x'])],
            ['POST', '/v2/account/locations/?upsert=true', fn() => $api->createLocation(['name' => 'x'], true)],
            ['PUT', '/v2/account/locations/8', fn() => $api->updateLocation('8', ['name' => 'x'])],
            ['GET', '/listings/v3/account/insights/google/'.$query, fn() => $api->getMetrics('google', ...$dates)],
            ['GET', '/listings/v3/account/insights/facebook/8'.$query.'&fields=a%2Cb', fn() => $api->getMetrics('facebook', $dates[0], $dates[1], ['a', 'b'], '8')],
            ['GET', '/listings/v3/account/insights/google-keywords/8?from=2024-01&to=2024-03', fn() => $api->getKeywords('2024-01', '2024-03', '8')],
            ['GET', '/listings/v3/account/ratings/google/'.$query, fn() => $api->getRatings('google', ...$dates)],
            ['GET', '/listings/v3/account/ratings/facebook/8'.$query, fn() => $api->getRatings('facebook', $dates[0], $dates[1], '8')],
            ['GET', '/v2/account/categories/google', fn() => $api->getNetworkCategories('google')],
        ];

        foreach($calls as [$method, $path, $call]) {
            $this->assertSame('{"ok":true}', $call());

            $request = $this->lastRequest();

            $this->assertSame($method.' https://api.test.pinmeto.com'.$path, $request->method().' '.$request->url());
            $this->assertSame(['Bearer token-app'], $request->header('Authorization'));
            $this->assertSame($method === 'GET' ? '' : '{"name":"x"}', $request->body());
        }
    }

    public function testStoreIdDoesNotChangeTheEndpoint(): void
    {
        $api = $this->client();

        foreach(['google-hq' => 'google-hq', 'token-1' => 'token-1', 'categories/1' => 'categories%2F1', 'a/b?c=1 #{d}' => 'a%2Fb%3Fc%3D1%20%23%7Bd%7D'] as $store_id => $encoded) {
            $api->getLocation($store_id);
            $this->assertSame('https://api.test.pinmeto.com/v2/account/locations/'.$encoded, $this->lastRequest()->url());
            $this->assertSame(['Bearer token-app'], $this->lastRequest()->header('Authorization'));

            $api->getRatings('google', 'a', 'b', $store_id);
            $this->assertSame('https://api.test.pinmeto.com/listings/v3/account/ratings/google/'.$encoded.'?from=a&to=b', $this->lastRequest()->url());
        }
    }

    public function testTokenIsReusedOnlyForTheSameConfiguration(): void
    {
        $this->client();
        $this->client();
        Http::assertSentCount(1);

        $this->client(['mode' => 'live']);
        $this->assertSame('https://api.pinmeto.com/oauth/token', $this->lastRequest()->url());

        $this->client(['account_id' => 'other']);
        $this->client(['app_secret' => 'other']);
        $this->client(['app_id' => 'other'])->getLocations();
        Http::assertSentCount(6);
        $this->assertSame(['Bearer token-other'], $this->lastRequest()->header('Authorization'));
    }

    public function testTokenIsRenewedBeforeItExpires(): void
    {
        $this->client();
        $this->travel(3530)->seconds();
        $this->client();
        Http::assertSentCount(1);

        $this->travel(20)->seconds();
        $this->client();
        Http::assertSentCount(2);

        // A token that is valid for less than one minute is used, but not cached
        $this->client(['app_id' => 'short-app'])->getLocations();
        $this->assertSame(['Bearer token-short-app'], $this->lastRequest()->header('Authorization'));
        $this->client();
        Http::assertSentCount(5);
    }

    public function testHttpErrorReturnsTheBodyByDefault(): void
    {
        $api = $this->client();

        $this->assertSame('{"error":"not found"}', $api->getLocation('missing'));
        $this->assertSame(404, $api->getLastStatusCode());

        $api->getLocation('8');
        $this->assertSame(200, $api->getLastStatusCode());
    }

    public function testHttpErrorThrowsWhenEnabled(): void
    {
        $api = $this->client(['throw_on_http_error' => true]);

        $this->assertSame('{"ok":true}', $api->getLocation('8'));

        try {
            $api->getLocation('missing');
            $this->fail('An ApiException was expected');
        } catch(ApiException $e) {
            $this->assertSame(404, $e->getStatusCode());
            $this->assertSame('{"error":"not found"}', $e->getResponseBody());
        }
    }

    public function testRejectedCredentialsThrow(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage("Could not retrieve the token's value");

        $this->client(['app_id' => 'bad-app']);
    }

    public function testInvalidConfigurationIsRejected(): void
    {
        foreach(['app_id' => '', 'app_secret' => '', 'account_id' => '', 'mode' => 'other'] as $key => $value) {
            $valid = config('pinmeto.'.$key);

            try {
                $this->client([$key => $value]);
            } catch(Exception $e) {
                $this->assertStringContainsString($key === 'mode' ? 'working mode' : $key, $e->getMessage());
                config(['pinmeto.'.$key => $valid]);
                continue;
            }

            $this->fail('The invalid `'.$key.'` value was accepted');
        }

        Http::assertSentCount(0);
    }

    public function testConfigFileCanBePublished(): void
    {
        $this->assertSame('test', config('pinmeto.mode'));
        $this->assertSame([config_path('pinmeto.php')], array_values(PinMeToServiceProvider::pathsToPublish(PinMeToServiceProvider::class, 'pinmeto-config')));
    }
}
