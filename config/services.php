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

    // LiveKit Cloud (mục 6.1) — gói Build free, lấy tại https://cloud.livekit.io
    'livekit' => [
        'host' => env('LIVEKIT_HOST'),           // vd: https://xxx.livekit.cloud (WebSocket client dùng wss://)
        'api_key' => env('LIVEKIT_API_KEY'),
        'api_secret' => env('LIVEKIT_API_SECRET'),
        // Bucket S3 nơi Egress ghi file (mục 6.3.6) — dùng chung disk 's3' đã có sẵn trong filesystems.php
        's3_bucket' => env('AWS_BUCKET'),
        's3_region' => env('AWS_DEFAULT_REGION'),
        's3_access_key' => env('AWS_ACCESS_KEY_ID'),
        's3_secret' => env('AWS_SECRET_ACCESS_KEY'),
    ],

    // Google Gemini API (gói free, mục 2.5) — lấy API key tại https://aistudio.google.com
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash'),
    ],


];
