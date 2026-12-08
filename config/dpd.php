<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | DPDServices (shipments, labels, protocols, courier pickups)
    |--------------------------------------------------------------------------
    |
    | Login, password and master FID configured by DPD Polska for the
    | customer. The payer FID (numkat) defaults to the master FID. The demo
    | environment (dpdservicesdemo.dpd.com.pl) accepts the credentials
    | published by DPD: test / thetu4Ee / 1495.
    |
    */

    'login' => env('DPD_LOGIN'),

    'password' => env('DPD_PASSWORD'),

    'master_fid' => env('DPD_MASTER_FID'),

    'payer_fid' => env('DPD_PAYER_FID'),

    'sandbox' => (bool) env('DPD_SANDBOX', false),

    'timeout' => (int) env('DPD_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of requests that are safe
    | to repeat (tracking, pickup points, postal code and pickup window
    | lookups, labels of registered parcels) are retried with an exponential
    | delay (attempts is the total number of tries, 1 disables retrying).
    | Registering packages, generating protocols and ordering pickups are never
    | retried, because DPD offers no idempotency key for them.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('DPD_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('DPD_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('DPD_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Labels
    |--------------------------------------------------------------------------
    |
    | Format PDF, ZPL or EPL; page A4 or LBL_PRINTER (label printer); type
    | BIC3 (standard) or EXTENDED.
    |
    */

    'labels' => [
        'format' => env('DPD_LABEL_FORMAT', 'PDF'),
        'page' => env('DPD_LABEL_PAGE', 'LBL_PRINTER'),
        'type' => env('DPD_LABEL_TYPE', 'BIC3'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default sender
    |--------------------------------------------------------------------------
    */

    'sender' => [
        'company' => env('DPD_SENDER_COMPANY'),
        'name' => env('DPD_SENDER_NAME'),
        'address' => env('DPD_SENDER_ADDRESS'),
        'city' => env('DPD_SENDER_CITY'),
        'postal_code' => env('DPD_SENDER_POSTAL_CODE'),
        'country_code' => env('DPD_SENDER_COUNTRY', 'PL'),
        'phone' => env('DPD_SENDER_PHONE'),
        'email' => env('DPD_SENDER_EMAIL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | InfoServices (tracking)
    |--------------------------------------------------------------------------
    |
    | Tracking uses separate credentials with a channel, issued by DPD.
    |
    | The "dpd:track" command dispatches ShipmentStatusChanged when the latest
    | event of a waybill changes. Without arguments it tracks the waybills
    | returned by the resolver: an invokable class, resolved from the
    | container, returning an iterable of waybills (e.g. of undelivered
    | orders). The last seen status is kept in the cache store for "ttl"
    | seconds.
    |
    */

    'tracking' => [
        'login' => env('DPD_TRACKING_LOGIN'),
        'password' => env('DPD_TRACKING_PASSWORD'),
        'channel' => env('DPD_TRACKING_CHANNEL'),
        'language' => env('DPD_TRACKING_LANGUAGE', 'PL'),
        'resolver' => null,
        'cache_store' => env('DPD_TRACKING_CACHE_STORE'),
        'ttl' => (int) env('DPD_TRACKING_TTL', 60 * 60 * 24 * 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | MyPudo (pickup points)
    |--------------------------------------------------------------------------
    */

    'pudo' => [
        'key' => env('DPD_PUDO_KEY'),
    ],

];
