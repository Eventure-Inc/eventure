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

    /*
    | Gemini powers the AI event planner: the text model reads the host's
    | requests and writes suggestions, the image model paints cover photos.
    */
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'text_model' => env('GEMINI_TEXT_MODEL', 'gemini-3.5-flash'),
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-3.1-flash-image'),
        // Theme-card illustrations: a faster model, since hosts wait on them.
        'illustration_model' => env('GEMINI_ILLUSTRATION_MODEL', 'gemini-3.1-flash-lite-image'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 90),
    ],

    /*
    | Server-side Places API (New) access for the AI planner's venue search.
    | Separate from VITE_GOOGLE_MAPS_API_KEY, which is shipped to browsers
    | and restricted by referrer; this one must be restricted by IP/API.
    */
    'google_places' => [
        'key' => env('GOOGLE_PLACES_API_KEY'),
        'base_url' => env('GOOGLE_PLACES_BASE_URL', 'https://places.googleapis.com/v1'),
    ],

    /*
    | Reverse geocoding for the AI planner's "use my location" fill-in. Reuses
    | the Places key above; the Geocoding API must also be enabled for it.
    */
    'google_geocoding' => [
        'base_url' => env('GOOGLE_GEOCODING_BASE_URL', 'https://maps.googleapis.com/maps/api/geocode'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
