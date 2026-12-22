# Changelog

## v1.0.0-beta.1 - Unreleased

This version has breaking changes. Please read the [upgrade guide](UPGRADE.md). It was tested with simulated API responses and compared with the PinMeTo API specifications, but not tested with a real PinMeTo account.

### Changed
* The package is now a layer over the [standalone PHP library](https://github.com/liviu-hariton/pinmeto-php-api) and has the same methods
* The locations and the categories use the Locations API v4, and the metrics use the Insights API v4
* The methods return arrays instead of JSON strings
* The HTTP errors always throw an exception, with a class for each type of error
* The access token is requested by the first API call, not when the dependency is injected
* PHP 8.2 and Laravel 12 are the minimum versions

### Added
* `iterateLocations()`, `getBrandPagesMetrics()`, `getLabels()`, `getServiceAreas()`, `getCountries()`, `getStates()`, `getGoogleAttributes()` and `getGoogleServices()`
* `uploadLocationImage()`, `uploadCoverImage()` and `uploadProfileImage()`
* `publish` parameter for `createLocation()` and `updateLocation()`
* Apple metrics, and Foursquare, Here, TomTom and Overture categories

### Removed
* `throw_on_http_error` option
* `$fields` parameter of `getMetrics()`
* `LHDev\PinmetoLaravel\ApiException` class and the public constants of the `Pinmeto` class

## v0.2.1 - 2026-12-22

This version was tested with simulated API responses, not with a real PinMeTo account. If you find a problem, please [open an issue](https://github.com/liviu-hariton/pinmeto-laravel/issues).

### Fixed
* The cached access token is no longer shared between different accounts, credentials or working modes
* Store IDs that contain words such as `google`, `facebook` or `token` no longer change the API endpoint that is called
* Store IDs are URL-encoded. If you already encode them in your code, remove that encoding
* The access token request body is form encoded, as described in the PinMeTo documentation
* The access token is renewed one minute before it expires
* The package works without publishing its config file

### Added
* Support for Laravel 11, 12 and 13
* `throw_on_http_error` option, to throw an `ApiException` for the `4xx` and `5xx` responses
* `getLastStatusCode()` method
* `pinmeto-config` tag for the `vendor:publish` command
* Automated tests
