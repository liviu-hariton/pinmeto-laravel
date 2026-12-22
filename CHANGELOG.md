# Changelog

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
