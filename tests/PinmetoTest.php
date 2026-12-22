<?php

declare(strict_types=1);

namespace LHDev\PinmetoLaravel\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LHDev\PinMeToAPI\AuthenticationException;
use LHDev\PinMeToAPI\ConnectionException;
use LHDev\PinMeToAPI\NotFoundException;
use LHDev\PinMeToAPI\RateLimitException;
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
                    : Http::response(['access_token' => 'token-'.$app_id, 'expires_in' => 3600]);
            }

            if(preg_match('~/status-(\d+)$~', $request->url(), $matches)) {
                return Http::response('{"message":"Failed"}', (int)$matches[1], ['X-RateLimit-Reset' => '1796634922']);
            }

            return Http::response('{"ok":true}');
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

    public function testInjectionDoesNotCallTheApi(): void
    {
        $this->client();

        Http::assertSentCount(0);
    }

    public function testTokenRequest(): void
    {
        $this->client()->getLabels();

        $request = Http::recorded()->first()[0];

        $this->assertSame('POST https://api.test.pinmeto.com/oauth/token', $request->method().' '.$request->url());
        $this->assertSame(['application/x-www-form-urlencoded'], $request->header('Content-Type'));
        $this->assertSame(['Basic '.base64_encode('app:secret')], $request->header('Authorization'));
        $this->assertSame('grant_type=client_credentials', $request->body());
    }

    public function testRequests(): void
    {
        $api = $this->client();
        $locations = 'https://locations.api.test.pinmeto.com/v4/account/locations';
        $listings = 'https://api.test.pinmeto.com/listings/';

        $calls = [
            ['GET '.$locations.'?page=2&fields=storeId%2Cname', '', fn() => $api->getLocations(['page' => 2, 'fields' => ['storeId', 'name']])],
            ['GET '.$locations.'/a%2Fb%3Fc%20%7Bd%7D', '', fn() => $api->getLocation('a/b?c {d}')],
            ['POST '.$locations.'?upsert=true&publish=false', '{"name":"x"}', fn() => $api->createLocation(['name' => 'x'], true, false)],
            ['PATCH '.$locations.'/google-hq', '{"name":"x"}', fn() => $api->updateLocation('google-hq', ['name' => 'x'])],
            ['GET '.$listings.'v4/account/locations/8/insights/apple?from=a&to=b', '', fn() => $api->getMetrics('apple', 'a', 'b', '8')],
            ['GET '.$listings.'v3/account/ratings/google?from=a&to=b', '', fn() => $api->getRatings('google', 'a', 'b')],
        ];

        foreach($calls as [$expected, $body, $call]) {
            $this->assertSame(['ok' => true], $call());

            $request = $this->lastRequest();

            $this->assertSame($expected, $request->method().' '.$request->url());
            $this->assertSame($body, $request->body());
            $this->assertSame($body === '' ? [] : ['application/json'], $request->header('Content-Type'));
            $this->assertSame(['Bearer token-app'], $request->header('Authorization'));
        }
    }

    public function testImageUpload(): void
    {
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $path = tempnam(sys_get_temp_dir(), 'pinmeto');
        file_put_contents($path, $image);

        try {
            $this->client()->uploadCoverImage(['1', '2'], $path, ['GOOGLE', 'FACEBOOK'], false);
        } finally {
            unlink($path);
        }

        $request = $this->lastRequest();
        $this->assertSame('https://media.api.test.pinmeto.com/media/v1/account/coverImage?autoApprove=false', $request->url());
        $this->assertStringStartsWith('multipart/form-data; boundary=', $request->header('Content-Type')[0]);

        // The parts of the form, without the headers that are not important
        preg_match_all('~name="([^"]+)"(?:; filename="([^"]+)")?\r\n(.*?)\r\n\r\n(.*?)\r\n--~s', $request->body(), $parts, PREG_SET_ORDER);
        $contents = array_column($parts, 4, 1);
        ksort($contents);

        $this->assertSame(['autoApprove' => 'false', 'image' => $image, 'networks' => 'GOOGLE,FACEBOOK', 'storeIds' => '1,2'], $contents);
        $this->assertStringContainsString('filename="'.basename($path).'"', $request->body());
        $this->assertStringContainsString('Content-Type: image/png', $request->body());
    }

    public function testTokenIsKeptInTheApplicationCache(): void
    {
        $this->client()->getLabels();
        $this->client()->getLabels();
        Http::assertSentCount(3);

        Cache::flush();
        $this->client()->getLabels();
        Http::assertSentCount(5);

        $this->travel(3550)->seconds();
        $this->client()->getLabels();
        Http::assertSentCount(7);
    }

    public function testTokenIsNotSharedBetweenConfigurations(): void
    {
        $this->client()->getLabels();

        foreach([['mode' => 'live'], ['account_id' => 'other'], ['app_secret' => 'other'], ['app_id' => 'other']] as $index => $config) {
            $this->client($config)->getLabels();
            Http::assertSentCount(2 * ($index + 2));
        }

        $this->assertSame(['Bearer token-other'], $this->lastRequest()->header('Authorization'));
    }

    public function testRejectedTokenIsForgotten(): void
    {
        try {
            $this->client()->getLocation('status-401');
            $this->fail('An AuthenticationException was expected');
        } catch(AuthenticationException) {
            $this->client()->getLabels();
            Http::assertSentCount(4);
        }
    }

    public function testErrors(): void
    {
        try {
            $this->client()->getLocation('status-429');
            $this->fail('A RateLimitException was expected');
        } catch(RateLimitException $e) {
            $this->assertSame(1796634922, $e->getResetTime());
        }

        $this->expectException(NotFoundException::class);
        $this->client()->getLocation('status-404');
    }

    public function testRejectedCredentials(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->client(['app_id' => 'bad-app'])->getLabels();
    }

    public function testConnectionProblem(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());

        // Nothing listens on this port
        Http::globalRequestMiddleware(fn($request) => $request->withUri($request->getUri()->withScheme('http')->withHost('127.0.0.1')->withPort(1)));

        $this->expectException(ConnectionException::class);
        $this->client()->getLabels();
    }

    public function testInvalidConfiguration(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->client(['account_id' => '']);
    }

    public function testConfigFileCanBePublished(): void
    {
        $this->assertSame('test', config('pinmeto.mode'));
        $this->assertSame([config_path('pinmeto.php')], array_values(PinMeToServiceProvider::pathsToPublish(PinMeToServiceProvider::class, 'pinmeto-config')));
    }
}
