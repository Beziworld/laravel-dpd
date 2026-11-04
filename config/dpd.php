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
    */

    'tracking' => [
        'login' => env('DPD_TRACKING_LOGIN'),
        'password' => env('DPD_TRACKING_PASSWORD'),
        'channel' => env('DPD_TRACKING_CHANNEL'),
        'language' => env('DPD_TRACKING_LANGUAGE', 'PL'),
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
