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

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'daily_limit' => (int) env('SMS_DAILY_LIMIT', 1000), // kunlik byudjet: 80% dan keyin faqat kirish kodlari (SEC-07)
    ],

    // Kod so‘rashdagi CAPTCHA (Cloudflare Turnstile), faqat shubhali holatda; bo‘sh bo‘lsa o‘chiq (SEC-07)
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET'),
    ],

    // Oxirgi muvaffaqiyatli zaxira belgisi (deploy/backup.sh); bo‘sh bo‘lsa tekshirilmaydi
    'backup' => ['marker' => env('BACKUP_MARKER')],

    'telegram' => [
        'driver' => env('TELEGRAM_DRIVER', 'log'), // log | bot
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'bot' => env('TELEGRAM_BOT_USERNAME'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    'eskiz' => [
        'email' => env('ESKIZ_EMAIL'),
        'password' => env('ESKIZ_PASSWORD'),
        'from' => env('ESKIZ_FROM', '4546'),
    ],

];
