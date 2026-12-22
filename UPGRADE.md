# Upgrade guide

## From v0.2 to v1.0

You need PHP 8.2 and Laravel 12 or newer. If you use an older version, or if you still need the Locations API v2, stay on `^0.2.1`.

The class name, the dependency injection and the credentials in your `.env` file don't change. The methods are now the same as in the standalone PHP library, so please follow its [upgrade guide](https://github.com/liviu-hariton/pinmeto-php-api/blob/main/UPGRADE.md) for:

* the responses, which are arrays instead of JSON strings
* the locations pagination and updates
* the `getMetrics()` parameters

These changes are specific to the Laravel package:

* Remove `PINMETO_THROW_ON_HTTP_ERROR` from your `.env` file and `throw_on_http_error` from `config/pinmeto.php`. Error responses always throw an exception now.
* Replace `LHDev\PinmetoLaravel\ApiException` with `LHDev\PinMeToAPI\ApiException`, or with one of the more specific exceptions.
* The API is not called when `Pinmeto` is injected. Wrong credentials are reported by the first method that you call.
