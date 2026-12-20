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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    // Smart Scan (paid add-on) reads water meter photos with the Claude API: a cheap model finds the number window,
    // a stronger one reads the cut-out. Without a key the add-on is shown but cannot read.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'meter_find_model' => env('SMART_SCAN_FIND_MODEL', 'claude-haiku-5-5'),
        'meter_read_model' => env('SMART_SCAN_READ_MODEL', 'claude-sonnet-5-5'),
        'receipt_model' => env('SMART_SCAN_RECEIPT_MODEL', 'claude-haiku-5-5'),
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

    // WhatsApp chatbot: tenants' numbers saved without a country code (e.g. 012-...) get this one.
    'chatbot_whatsapp' => [
        'country_code' => env('CHATBOT_WHATSAPP_COUNTRY_CODE', '60'),
    ],

];
