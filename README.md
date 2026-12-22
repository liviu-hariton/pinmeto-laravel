# PinMeTo Laravel package

A Laravel PHP package that provides convenient access to the [PinMeTo](https://www.pinmeto.com/) API, allowing users to interact with PinMeTo's locations data and metrics.

> [!IMPORTANT]
> **This package is not tested against a real PinMeTo account.** I don't have access to one. The automated tests use simulated API responses, and the requests were compared with the API specifications that PinMeTo publishes, but the real API can behave differently. Please check it with your own account before you use it in production, and [open an issue](https://github.com/liviu-hariton/pinmeto-laravel/issues) if something doesn't work.

## Overview
Integration with PinMeTo offers the ability to fetch information and send updates through PinMeTo API for:

* Locations
* Insights (Google&trade;, Facebook&trade; and Apple&trade;)
* Keywords (Google&trade;)
* Ratings (Google&trade; and Facebook&trade;)
* Images

It is a layer over the [standalone PHP library](https://github.com/liviu-hariton/pinmeto-php-api) that uses the HTTP client and the cache of your Laravel application. If you are using a `0.x` version, please read the [upgrade guide](UPGRADE.md).

## Table Of Content
* [Requirements](#requirements)
* [Installation](#installation)
* [Usage](#usage)
  * [Locations](#locations)
  * [Metrics, keywords and ratings](#metrics-keywords-and-ratings)
  * [Categories, labels, countries and service areas](#categories-labels-countries-and-service-areas)
  * [Images](#images)
* [Error handling](#error-handling)
* [Access token cache](#access-token-cache)
* [Testing your application](#testing-your-application)
* [Tests](#tests)
* [License](#license)
* [PinMeTo official API documentation](#pinmeto-official-api-documentation)
* [Disclaimer](#disclaimer)
* [Standalone PHP library](#standalone-php-library)

## Requirements

* a [PinMeTo](https://www.pinmeto.com/login) user account with API access enabled
* PHP >= 8.2
* [Laravel](https://github.com/laravel/laravel) 12 or 13. For Laravel 10 and 11, use the version `^0.2.1`
* [Guzzle](https://github.com/guzzle/guzzle) >= 7.8

## Installation

You can install the PinMeTo Laravel package via Composer. Run the following command in your terminal:

```bash
composer require liviu-hariton/pinmeto-laravel
```

Until the final v1.0.0 version is released, use the beta version. The standalone library is also a beta version, so you need to add both:

```bash
composer require liviu-hariton/pinmeto-laravel:^1.0@beta liviu-hariton/pinmeto-php-api:^1.0@beta
```

Laravel will automatically register the package.

If you want to change the config file of this package, publish it with this command

```bash
php artisan vendor:publish --tag=pinmeto-config
```
The following config file will be published in `config/pinmeto.php`

```php
return [
    'app_id' => env('PINMETO_APP_ID', ''), // the PinMeTo `App ID`
    'app_secret' => env('PINMETO_APP_SECRET', ''), // the PinMeTo `App Secret`
    'account_id' => env('PINMETO_ACCOUNT_ID', ''), // the PinMeTo `Account ID`
    'mode' => env('PINMETO_MODE', 'test'), // the library working mode: `live` or `test` (defaults to `test`)
];
```
Edit your `.env` file and add the following to it:

```text
PINMETO_APP_ID=
PINMETO_APP_SECRET=
PINMETO_ACCOUNT_ID=
PINMETO_MODE=
```
You can get the `Account ID`, `App ID` and `App Secret` values from your [PinMeTo Account Settings](https://places.pinmeto.com/account-settings/)

The `PINMETO_MODE` can have one of the `test` or `live` values, depending on what stage of the PinMeTo API you want to use.

## Usage

Inject the dependency in your controller's methods. Every method returns the decoded response, as an array.

```php
<?php

namespace App\Http\Controllers;

use LHDev\PinmetoLaravel\Pinmeto;

class YourController extends Controller
{
    public function yourMethod(Pinmeto $pinmeto)
    {
        $location = $pinmeto->getLocation('8');

        /* ... rest of your code ... */
    }
}
```

The access token is requested by the first API call, so wrong credentials are only reported at that point. All the methods and their parameters are described in the [standalone library documentation](https://github.com/liviu-hariton/pinmeto-php-api#usage). These are the most common ones:

### Locations

```php
// All the locations. The pages are requested only when they are needed
foreach($pinmeto->iterateLocations() as $location) {
    echo $location['storeId'];
}

// One page
$result = $pinmeto->getLocations(['page' => 1, 'pageSize' => 50, 'fields' => ['storeId', 'name']]);
$locations = $result['data'];

// One location
$location = $pinmeto->getLocation('8');

// Create a location, or update it if it already exists
$pinmeto->createLocation(['storeId' => '8', 'name' => 'Your store name'], upsert: true);

// Change only some fields, and review the changes before they are published to the connected networks
$pinmeto->updateLocation('8', ['name' => 'The new store name'], publish: false);
```

The `address` and `location` changes of an existing location must be reviewed in PinMeTo before they are applied. Until then, you can find them in the `pendingChanges` key of the location.

### Metrics, keywords and ratings

The Store ID is optional. Without it, you get the data for all the locations.

```php
$metrics = $pinmeto->getMetrics('google', '2024-01-01', '2024-03-31', '8'); // `google`, `facebook` or `apple`
$metrics = $pinmeto->getBrandPagesMetrics('2024-01-01', '2024-03-31'); // the Facebook brand pages
$keywords = $pinmeto->getKeywords('2024-01', '2024-03', '8');
$ratings = $pinmeto->getRatings('facebook', '2024-01-01', '2024-03-31', '8'); // `google` or `facebook`
```

### Categories, labels, countries and service areas

```php
// `google`, `facebook`, `apple`, `bing`, `foursquare`, `here`, `tomtom` or `overture`
$categories = $pinmeto->getNetworkCategories('google');
$attributes = $pinmeto->getGoogleAttributes('gcid:barber_shop');
$services = $pinmeto->getGoogleServices('gcid:barber_shop');

$labels = $pinmeto->getLabels();
$countries = $pinmeto->getCountries();
$states = $pinmeto->getStates('SE');
$areas = $pinmeto->getServiceAreas('Lund');
```

### Images

```php
$pinmeto->uploadLocationImage('8', storage_path('app/image.jpg'));
$pinmeto->uploadCoverImage(['8', '9'], storage_path('app/cover.jpg'), ['GOOGLE', 'FACEBOOK']);

// Review the image in PinMeTo before it is published
$pinmeto->uploadProfileImage(['8'], storage_path('app/profile.png'), ['GOOGLE'], auto_approve: false);
```

The image must be a JPEG or a PNG file, up to 4.5 MB.

## Error handling

A failed call throws an exception from the `LHDev\PinMeToAPI` namespace. The [standalone library documentation](https://github.com/liviu-hariton/pinmeto-php-api#error-handling) lists all of them.

```php
use LHDev\PinMeToAPI\NotFoundException;
use LHDev\PinMeToAPI\PinMeToException;

try {
    $location = $pinmeto->getLocation('8');
} catch(NotFoundException) {
    // The location does not exist
} catch(PinMeToException $e) {
    // Any other problem
    report($e);
}
```

## Access token cache

The access token is valid for one hour and PinMeTo limits how many tokens you can request. The package keeps the token in the default cache store of your application, so use a persistent store (not `array` or `null`) in production.

## Testing your application

The requests are sent with the Laravel HTTP client, so you can fake the responses in your tests:

```php
Http::fake([
    '*/oauth/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
    'locations.api.test.pinmeto.com/*' => Http::response(['storeId' => '8', 'name' => 'Your store name']),
]);
```

## Tests

```bash
composer install
composer test
```

The tests don't call the PinMeTo API and don't need credentials.

## License
This library is licensed under the MIT License. See the [LICENSE.md](LICENSE.md) file for details.

## PinMeTo official API documentation
* [Locations API v4](https://api.pinmeto.com/documentation/locations/v4/)
* [Insights API v4](https://api.pinmeto.com/documentation/v4/) (metrics)
* [Insights API v3](https://api.pinmeto.com/documentation/v3/) (keywords and ratings)
* [Media API v1](https://api.pinmeto.com/documentation/media/v1/)
* [Overview and authentication](https://github.com/PinMeTo/documentation)

The [Insights API v2](https://github.com/PinMeTo/documentation/blob/master/docs/insights-v2.md) (GraphQL, for reviews) is not covered, because its schema is only available to PinMeTo accounts.

## Disclaimer
I am not affiliated with PinMeTo and I don't have access to a PinMeTo account, so the code is not tested against the real API. I am a developer who sees the value of their location services and wanted to create tools to simplify integration for the PHP community.

While this library facilitate integration with PinMeTo's location services API, it is a separate entity maintained and supported by me. Any issues, questions, or inquiries related to these library should be directed to me and not to PinMeTo.

I greatly appreciate the availability of PinMeTo's API, which has enabled me to create this library and enhance the functionality of applications that rely on location-based services. However, the development and maintenance of this library is solely my responsibility (and any contributors to this repository).

Feel free to explore this library here on GitHub, contribute, and make the most of PinMeTo’s powerful location services!

## Standalone PHP library
A standalone PHP library is available also [here](https://github.com/liviu-hariton/pinmeto-php-api).
