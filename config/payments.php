<?php

return [
    'driver' => env('PAYMENT_DRIVER', 'simulated'),

    'webhook_token' => env('PAYMENT_WEBHOOK_TOKEN'),

    'timeout' => (int) env('PAYMENT_TIMEOUT', 10),

    'asaas' => [
        'api_key' => env('ASAAS_API_KEY'),
        'base_url' => env('ASAAS_BASE_URL', 'https://api-sandbox.asaas.com/v3'),
    ],
];
