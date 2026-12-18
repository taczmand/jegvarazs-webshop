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

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'openai' => [
        'enabled' => env('OPENAI_ENABLED', true),
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com'),
    ],

    'product_search' => [
        // legacy: AI-enriched + LIKE based search
        // fulltext: FULLTEXT(search_text) boolean prefix search + optional fuzzy fallback
        'engine' => env('PRODUCT_SEARCH_ENGINE', 'normal'),
    ],

    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY', '6Le1aA4sAAAAAPRyuiMD79NOT2oYekHfOdhNC6Fr'),
        'secret' => env('RECAPTCHA_SECRET_KEY', '6Le1aA4sAAAAAPQCX01qczEUwunjqGc_tTx_SNKa'),
        'minimum_score' => env('RECAPTCHA_MINIMUM_SCORE', 0.5),
    ],

    'google' => [
        'review_url' => env('GOOGLE_REVIEW_URL'),
    ],

];
