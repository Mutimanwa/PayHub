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
        'default_percentage' => (float) env('GATEWAY_DEFAULT_FEE_PERCENTAGE', 2.5),
        'default_fixed' => (float) env('GATEWAY_DEFAULT_FEE_FIXED', 0.30),
        'default_currency' => env('GATEWAY_DEFAULT_CURRENCY', 'USD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stratégie de Distribution des Webhooks
    |--------------------------------------------------------------------------
    */
    'webhooks' => [
        'max_retries' => (int) env('WEBHOOK_MAX_RETRIES', 5),
        'timeout' => (int) env('WEBHOOK_TIMEOUT_SECONDS', 10),
    ],

];