<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Préfixes des Clés API
    |--------------------------------------------------------------------------
    */
    'api_keys' => [
        'test_secret' => env('API_KEY_PREFIX_TEST_SECRET', 'sk_test_'),
        'test_public' => env('API_KEY_PREFIX_TEST_PUBLIC', 'pk_test_'),
        'live_secret' => env('API_KEY_PREFIX_LIVE_SECRET', 'sk_live_'),
        'live_public' => env('API_KEY_PREFIX_LIVE_PUBLIC', 'pk_live_'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuration des Frais de Transaction
    |--------------------------------------------------------------------------
    */
    'fees' => [
        'default_percentage' => env('GATEWAY_DEFAULT_FEE_PERCENTAGE', '2.5'),
        // Frais fixes par défaut en UNITÉS MINEURES par devise (30 = 0,30 USD/EUR ; 0 BIF).
        'default_fixed_minor' => [
            'BIF' => (int) env('GATEWAY_DEFAULT_FEE_FIXED_BIF_MINOR', 0),
            'default' => (int) env('GATEWAY_DEFAULT_FEE_FIXED_MINOR', 30),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Stratégie de Distribution des Webhooks
    |--------------------------------------------------------------------------
    */
    'webhooks' => [
        'max_retries' => (int) env('WEBHOOK_MAX_RETRIES', 5),
        'timeout' => (int) env('WEBHOOK_TIMEOUT_SECONDS', 10),
        // Fenêtre anti-rejeu des webhooks PSP entrants (±5 minutes par défaut).
        'incoming_tolerance_seconds' => (int) env('WEBHOOK_INCOMING_TOLERANCE_SECONDS', 300),
        // Exception de développement UNIQUEMENT (driver « fake » en APP_ENV=local).
        // Désactivée par défaut : sans secret ou sans signature, un webhook est rejeté 401.
        'allow_unsigned_fake' => (bool) env('PAYHUB_ALLOW_UNSIGNED_FAKE_WEBHOOK', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Quotas de requêtes par minute
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'api_key' => (int) env('API_RATE_LIMIT_PER_MINUTE', 100),
        'user' => (int) env('USER_RATE_LIMIT_PER_MINUTE', 300),
        'guest' => (int) env('GUEST_RATE_LIMIT_PER_MINUTE', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Paramètres d'initialisation (seeders)
    |--------------------------------------------------------------------------
    | Centralisés ici pour rester fonctionnels avec `php artisan config:cache`.
    */
    'seeders' => [
        'seed_demo' => (bool) env('PAYHUB_SEED_DEMO', false),
        'superadmin_email' => env('PAYHUB_SUPERADMIN_EMAIL'),
        'superadmin_password' => env('PAYHUB_SUPERADMIN_PASSWORD'),
        'demo_password' => env('PAYHUB_DEMO_PASSWORD', 'password123'),
    ],

];
