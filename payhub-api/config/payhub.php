<?php

use App\Infrastructure\PaymentProviders\Fake\FakeGateway;
use App\Infrastructure\PaymentProviders\Lumicash\LumicashGateway;
use App\Infrastructure\PaymentProviders\OrangeMoney\OrangeMoneyGateway;
use App\Infrastructure\PaymentProviders\Stripe\StripeGateway;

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
    | Fournisseurs de paiement (PSP) — M3
    |--------------------------------------------------------------------------
    */
    'providers' => [
        'connect_timeout' => (int) env('PAYHUB_PROVIDER_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('PAYHUB_PROVIDER_TIMEOUT', 15),
        'drivers' => [
            'fake' => FakeGateway::class,
            'sandbox-fake' => FakeGateway::class,
            'stripe' => StripeGateway::class,
            'orange-money' => OrangeMoneyGateway::class,
            'lumicash' => LumicashGateway::class,
        ],
        'fake' => [
            // Le simulateur est bloqué en production sauf opt-in explicite (compte de démo sandbox isolé).
            'allow_in_production' => filter_var(env('PAYHUB_ALLOW_FAKE_IN_PRODUCTION', false), FILTER_VALIDATE_BOOL),
            'checkout_base_url' => env('PAYHUB_FAKE_CHECKOUT_URL', 'https://sandbox.payhub.test/pay'),
            'ussd_prefix' => env('PAYHUB_FAKE_USSD_PREFIX', '*144*1*'),
        ],
        'stripe' => [
            'base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com/v1'),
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
        // Backoff (secondes) des tentatives de livraison des webhooks marchands : 1m, 5m, 15m, 1h, 6h.
        'retry_delays' => [60, 300, 900, 3600, 21600],
        'queue' => env('PAYHUB_WEBHOOK_QUEUE', 'webhooks'),
        'response_body_max_bytes' => (int) env('PAYHUB_WEBHOOK_RESPONSE_MAX_BYTES', 2048),
        // Fenêtre anti-rejeu des webhooks PSP entrants (±5 minutes par défaut).
        'incoming_tolerance_seconds' => (int) env('WEBHOOK_INCOMING_TOLERANCE_SECONDS', 300),
        // Exception de développement UNIQUEMENT (driver « fake » en APP_ENV=local).
        // Désactivée par défaut : sans secret ou sans signature, un webhook est rejeté 401.
        'allow_unsigned_fake' => (bool) env('PAYHUB_ALLOW_UNSIGNED_FAKE_WEBHOOK', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ordonnanceur financier (expiration & réconciliation) — M3
    |--------------------------------------------------------------------------
    */
    'scheduler' => [
        // Les paiements `processing` ne sont expirés qu'après cette grâce (le PSP peut encore répondre).
        'expiration_grace_minutes' => (int) env('PAYHUB_EXPIRATION_GRACE_MINUTES', 30),
        'reconcile_older_than_minutes' => (int) env('PAYHUB_RECONCILE_OLDER_THAN_MINUTES', 15),
        'reconcile_chunk_size' => (int) env('PAYHUB_RECONCILE_CHUNK_SIZE', 50),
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
    /*
    |--------------------------------------------------------------------------
    | Console marchande (Blade + Alpine)
    |--------------------------------------------------------------------------
    | La console consomme l'API publique en Bearer token (jamais de session
    | stateful). `api_url` est affiché dans l'écran « Clés API » et le SDK.
    */
    'frontend' => [
        'console_enabled' => (bool) env('PAYHUB_CONSOLE_ENABLED', true),
        'api_url' => env('VITE_API_URL', env('APP_URL', 'http://localhost:8000').'/api/v1'),
        'support_email' => env('PAYHUB_SUPPORT_EMAIL', 'support@payhub.example'),
    ],

    'seeders' => [
        'seed_demo' => (bool) env('PAYHUB_SEED_DEMO', false),
        'superadmin_email' => env('PAYHUB_SUPERADMIN_EMAIL'),
        'superadmin_password' => env('PAYHUB_SUPERADMIN_PASSWORD'),
        'demo_password' => env('PAYHUB_DEMO_PASSWORD', 'password123'),
    ],

];
