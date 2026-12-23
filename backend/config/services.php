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

    // Assistant : l'appel à Gemini se fait toujours depuis le serveur, la clé n'est jamais envoyée au navigateur.
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        // « -latest » : alias toujours valide, qui suit le dernier modèle rapide et économique.
        'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 40),
        'quota_utilisateur' => (int) env('GEMINI_QUOTA_UTILISATEUR', 20), // appels IA par utilisateur et par jour
        'quota_global' => (int) env('GEMINI_QUOTA_GLOBAL', 500),          // appels IA par jour pour toute la plateforme
    ],

    // Serveur Jitsi des cours en ligne (public par défaut, ou le vôtre).
    'jitsi' => [
        'url' => env('JITSI_URL', 'https://meet.jit.si'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];