<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'payment' => [
        'callback_token' => env('PAYMENT_CALLBACK_TOKEN'),
    ],

    'gemini' => [
        'key' => env('GEMINI_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        'url' => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/interactions'),
    ],

    'whatsapp' => [
        'base_url' => env('META_BASE_URL'),
        'version' => env('META_VERSION'),
        'endpoint' => env('META_ENDPOINT', 'messages'),
        'phone_id' => env('META_PHONE_ID'),
        'token' => env('META_TOKEN'),
        'public_number' => env('WHATSAPP_PUBLIC_NUMBER', '255748130185'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
