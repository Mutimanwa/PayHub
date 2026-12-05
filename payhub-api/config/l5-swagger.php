<?php

return [
    'default' => 'default',
    'documentations' => [
        'default' => [
            'api' => [
                'title' => 'PayHub API Documentation',
                'description' => 'Documentation de l\'API PayHub - Passerelle de paiement multi-entreprises',
                'version' => '1.0.0',
                'termsOfService' => 'https://payhub.com/terms',
                'contact' => [
                    'email' => 'support@payhub.com',
                ],
                'license' => [
                    'name' => 'MIT',
                    'url' => 'https://opensource.org/licenses/MIT',
                ],
            ],
            'routes' => [
                'api' => 'api/*',
            ],
            'paths' => [
                'base' => base_path('vendor/l5-swagger'),
                'docs_json' => storage_path('api-docs/api-docs.json'),
                'docs_yaml' => storage_path('api-docs/api-docs.yaml'),
                'annotations' => [
                    base_path('app'),
                ],
            ],
            'security' => [
                'bearerAuth' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'bearerFormat' => 'JWT',
                ],
                'apiKeyAuth' => [
                    'type' => 'apiKey',
                    'in' => 'header',
                    'name' => 'X-PUBLIC-KEY',
                ],
                'apiSecretAuth' => [
                    'type' => 'apiKey',
                    'in' => 'header',
                    'name' => 'X-SECRET-KEY',
                ],
            ],
            'generate_always' => env('L5_SWAGGER_GENERATE_ALWAYS', false),
            'generate_yaml_copy' => env('L5_SWAGGER_GENERATE_YAML_COPY', false),
            'proxy' => false,
            'additional_config_url' => null,
            'operations_sort' => env('L5_SWAGGER_OPERATIONS_SORT', null),
            'validator_url' => null,
            'ui' => [
                'display' => [
                    'dark_mode' => env('L5_SWAGGER_UI_DARK_MODE', false),
                ],
            ],
        ],
    ],
];
