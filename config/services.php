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

    // Graph API: WhatsApp templates and broadcasts (token and WABA per agent).
    'meta' => [
        'graph_version' => env('META_GRAPH_VERSION', 'v23.0'),
    ],

    // The n8n editor, where each agent with its own workflow is configured. Only used to link to it.
    'n8n' => [
        'url' => env('N8N_URL', 'https://agentic.codexpy.com'),
    ],

    // Sentiment of the replies to a broadcast. Without a key they stay unclassified.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'sentiment_model' => env('ANTHROPIC_SENTIMENT_MODEL', 'claude-haiku-5-5'),
    ],

];
