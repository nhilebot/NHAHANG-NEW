<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'gemini' => [
    'key' => env('GEMINI_API_KEY'), // Đảm bảo chữ GEMINI_API_KEY ở đây khớp với file .env
],
'bank' => [
    'id'      => env('BANK_ID', 'MB'),
    'account' => env('BANK_ACCOUNT'),
    'name'    => env('BANK_ACCOUNT_NAME'),
    'webhook_secret' => env('BANK_WEBHOOK_SECRET', 'aurora-local-secret'),
    'allow_simulate' => env('BANK_ALLOW_SIMULATE', env('APP_ENV') === 'local'),
],
];
