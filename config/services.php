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

    'tebar' => [
        'base_url' => env('TEBAR_API_BASE_URL', 'https://api.tebar.app/v1'),
        'api_key' => env('TEBAR_API_KEY'),
        'profile_id' => env('TEBAR_PROFILE_ID'),
        'timeout' => (int) env('TEBAR_API_TIMEOUT', 15),
        'upload_timeout' => (int) env('TEBAR_API_UPLOAD_TIMEOUT', 180),
    ],

    'aiograpi' => [
        'base_url' => env('AIOGRAPI_BASE_URL', 'https://aiograpi.nams.my.id'),
        'api_key' => env('AIOGRAPI_API_KEY', ''),
        'timeout' => (int) env('AIOGRAPI_TIMEOUT', 90),
        'call_timeout' => (int) env('AIOGRAPI_CALL_TIMEOUT', 120),
    ],

    'ai' => [
        'default_provider' => env('AI_PROVIDER', 'openai'),
        'openai' => [
            'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            'api_key' => env('OPENAI_API_KEY'),
            'text_model' => env('OPENAI_TEXT_MODEL', 'gpt-4o-mini'),
            'image_model' => env('OPENAI_IMAGE_MODEL', 'gpt-image-1'),
        ],
        'cloudflare' => [
            'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
            'api_token' => env('CLOUDFLARE_API_TOKEN'),
            'text_model' => env('CLOUDFLARE_TEXT_MODEL', '@cf/meta/llama-3.3-70b-instruct-fp8-fast'),
            'image_model' => env('CLOUDFLARE_IMAGE_MODEL', '@cf/runwayml/stable-diffusion-v1-5-img2img'),
        ],
    ],

    'mcp' => [
        'key' => env('MCP_KEY'),
    ],

];
