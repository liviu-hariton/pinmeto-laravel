<?php

namespace LHDev\PinmetoLaravel;

use Exception;
use stdClass;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class Pinmeto
{
    const _ENDPOINT_LIVE = 'https://api.pinmeto.com';
    const _ENDPOINT_TEST = 'https://api.test.pinmeto.com';

    const _API_VERSION_LOCATIONS = '2';
    const _API_VERSION_METRICS = '3';

    const _NETWORKS = [
        'google', 'facebook', 'bing', 'apple'
    ];

    private string $token;
    private string $endpoint;

    /**
     * Throw an `ApiException` when the API answers with an HTTP error status (4xx or 5xx)
     *
     * @var bool
     */
    private bool $throw_on_http_error = false;

    /**
     * The HTTP status code of the most recent API response
     *
     * @var int|null
     */
    private ?int $last_status_code = null;

    /**
     * The PinMeTo `App ID`
     *
     * @var string
     */
    private string $app_id;

    /**
     * The PinMeTo `App Secret`
     *
     * @var string
     */
    private string $app_secret;

    /**
     * The PinMeTo `Account ID`
     *
     * @var string
     */
    private string $account_id;

    /**
     * Constructor
     * Initialize it with your `Account ID`, `App ID` and `App Secret` values. You can get them / generate them inside
     * your PinMeTo Account Settings - https://places.pinmeto.com/account-settings/
     *
     * @param array $config_data Should contain the keys:<br>
     * 'app_id' - the PinMeTo `App ID`<br>
     * 'app_secret' - the PinMeTo `App Secret`<br>
     * 'account_id' - the PinMeTo `Account ID`<br>
     * 'mode' - the library working mode: `live` or `test`<br>
     * 'throw_on_http_error' - (optional) set it to `true` to get an `ApiException` for the 4xx and 5xx responses
     * (defaults to `false`)
     *
     * @throws Exception
     */
    public function __construct(array $config_data)
    {
        $this->saveConfig($config_data);

        $this->token = $this->authenticate();
    }

    /**
     * Validate configuration data
     *
     * @param array $config_data
     * @throws Exception
     */
    private function validateConfig(array $config_data): void
    {
        $required_credentials = ['app_id', 'app_secret', 'account_id'];

        // Check if the required credentials are provided
        foreach($required_credentials as $credential) {
            if(empty($config_data[$credential])) {
                throw new Exception("You need to provide the PinMeTo API credentials [`".implode('`, `', $required_credentials)."`]");
            }
        }

        // Check if the working mode is set
        if(empty($config_data['mode']) || !in_array($config_data['mode'], ['live', 'test'])) {
            throw new Exception("You need to provide the library working mode: `live` or `test`");
        }
    }

    /**
     * @throws Exception
     */
    private function saveConfig($config_data): void
    {
        $this->validateConfig($config_data);

        $this->app_id = $config_data['app_id'];
        $this->app_secret = $config_data['app_secret'];
        $this->account_id = $config_data['account_id'];

        $this->throw_on_http_error = (bool)($config_data['throw_on_http_error'] ?? false);

        $this->endpoint = $this->setEndpoint($config_data['mode']);
    }

    /**
     * Set the API endpoint based on the library's working mode. Possible values: `live` or `test`
     *
     * @var string $working_mode
     * @return string
     */
    private function setEndpoint(string $working_mode): string
    {
        return $working_mode === 'live' ? self::_ENDPOINT_LIVE : self::_ENDPOINT_TEST;
    }

    /**
     * Get the API Access Token from the application's cache or request a new one if it is missing or it has expired
     *
     * @return string
     * @throws Exception
     */
    private function authenticate(): string
    {
        // The token is never shared between different accounts, credentials or working modes
        $cache_key = 'pinmeto_token_'.hash('sha256', implode("\n", [$this->endpoint, $this->account_id, $this->app_id, $this->app_secret]));

        $token = Cache::get($cache_key);

        if(is_string($token) && $token !== '') {
            return $token;
        }

        $response = Http::withBasicAuth($this->app_id, $this->app_secret)
            ->asForm()
            ->post($this->endpoint.'/oauth/token', ['grant_type' => 'client_credentials']);

        $this->last_status_code = $response->status();

        $result = json_decode($response->body());

        if($response->status() >= 400 || empty($result->access_token)) {
            throw new ApiException("Could not retrieve the token's value", $response->status(), $response->body());
        }

        // Renew the token one minute early, so it does not expire during a request
        Cache::put($cache_key, $result->access_token, (int)($result->expires_in ?? 0) - 60);

        return $result->access_token;
    }

    /**
     * Build the base URL for the Locations V2 API
     *
     * @return string
     */
    private function locationsUrl(): string
    {
        return $this->endpoint.'/v'.self::_API_VERSION_LOCATIONS.'/'.rawurlencode($this->account_id).'/';
    }

    /**
     * Build the base URL for the Metrics V3 API
     *
     * @return string
     */
    private function metricsUrl(): string
    {
        return $this->endpoint.'/listings/v'.self::_API_VERSION_METRICS.'/'.rawurlencode($this->account_id).'/';
    }

    /**
     * Call the API and get the requested data, if available
     *
     * @param string $url The full URL to call
     * @param array $parameters Any data that should be transmitted
     * @param string $method The HTTP method
     * @return string
     * @throws Exception
     */
    private function connect(string $url, array $parameters = [], string $method = 'GET'): string
    {
        $request = Http::withToken($this->token)->asJson();

        if($method === 'GET') {
            $response = $request->get($url.(count($parameters) > 0 ? '?'.http_build_query($parameters) : ''));
        } else {
            $response = $request->{strtolower($method)}($url, $parameters);
        }

        $this->last_status_code = $response->status();

        if($this->throw_on_http_error && $response->status() >= 400) {
            throw new ApiException('The API request failed with the HTTP status '.$response->status(), $response->status(), $response->body());
        }

        return $response->body();
    }

    /**
     * Get the HTTP status code of the most recent API response
     *
     * @return int|null
     */
    public function getLastStatusCode(): ?int
    {
        return $this->last_status_code;
    }

    /**
     * Get all available locations
     *
     * @param array (optional) $parameters Possible keys:<br>
     * `pagesize` - Number of locations that should be returned (default: 100, maximum: 250)<br>
     * `next` - Id of starting point to next page<br>
     * `before` - Id of starting point to previous page
     *
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function getLocations(array $parameters = []): bool|string|stdClass
    {
        return $this->connect($this->locationsUrl().'locations', $parameters);
    }

    /**
     * Get the details for a specific location
     *
     * @param string $store_id
     * @return bool|stdClass|string
     * @throws Exception
     */
    public function getLocation(string $store_id): bool|string|stdClass
    {
        return $this->connect($this->locationsUrl().'locations/'.rawurlencode($store_id));
    }

    /**
     * Create a new location
     *
     * @param array $parameters
     * @param bool $upsert
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function createLocation(array $parameters = [], bool $upsert = false): bool|string|stdClass
    {
        return $this->connect($this->locationsUrl().'locations/'.($upsert ? '?upsert=true' : ''), $parameters, 'POST');
    }

    /**
     * Update an existing location
     *
     * @param string $store_id
     * @param array $parameters
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function updateLocation(string $store_id, array $parameters = []): bool|string|stdClass
    {
        return $this->connect($this->locationsUrl().'locations/'.rawurlencode($store_id), $parameters, 'PUT');
    }

    /**
     * Get the metrics data for all locations or for a specific location
     *
     * @param string $source The data source (`google` or `facebook`))
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM-DD format
     * @param array $fields The specific fields values that should be returned (if none provided, it returns everything)).
     * All available fields are described here https://api.pinmeto.com/documentation/v3/
     *
     * @param string $store_id (optional) The specific Store ID
     * @return bool|stdClass|string
     * @throws Exception
     */
    public function getMetrics(string $source, string $from_date, string $to_date, array $fields = [], string $store_id = ''): bool|string|stdClass
    {
        if(!in_array($source, ['google', 'facebook'])) {
            throw new Exception("You need to provide a valid source - `google` or `facebook`");
        }

        $parameters = [
            'from' => $from_date,
            'to' => $to_date,
        ];

        if(count($fields) > 0) {
            $parameters['fields'] = implode(",", $fields);
        }

        return $this->connect($this->metricsUrl().'insights/'.$source.'/'.rawurlencode($store_id), $parameters);
    }

    /**
     * Get the Google keywords for all locations or for a specific location
     *
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM format
     * @param string $store_id (optional) The specific Store ID
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function getKeywords(string $from_date, string $to_date, string $store_id = ''): bool|string|stdClass
    {
        $parameters = [
            'from' => $from_date,
            'to' => $to_date,
        ];

        return $this->connect($this->metricsUrl().'insights/google-keywords/'.rawurlencode($store_id), $parameters);
    }

    /**
     * Get the ratings data for all locations or for a specific location
     *
     * @param string $source The data source (`google` or `facebook`))
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $store_id (optional) The specific Store ID
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function getRatings(string $source, string $from_date, string $to_date, string $store_id = ''): bool|string|stdClass
    {
        if(!in_array($source, ['google', 'facebook'])) {
            throw new Exception("You need to provide a valid source - `google` or `facebook`");
        }

        $parameters = [
            'from' => $from_date,
            'to' => $to_date,
        ];

        return $this->connect($this->metricsUrl().'ratings/'.$source.'/'.rawurlencode($store_id), $parameters);
    }

    /**
     * Get the categories for a specific network
     *
     * @param string $network The network name (`google` or `apple` or `facebook` or `bing`)
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function getNetworkCategories(string $network): bool|string|stdClass
    {
        if(!in_array($network, self::_NETWORKS)) {
            throw new Exception("The provided network name is not valid. Possible values: `".implode('`, `', self::_NETWORKS)."`");
        }

        return $this->connect($this->locationsUrl().'categories/'.$network);
    }
}
