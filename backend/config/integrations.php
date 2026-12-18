<?php

declare(strict_types=1);

return [
    'drivers' => [
        'fiscal' => env('FISCAL_GATEWAY', 'fake'),
        'payments' => env('PAYMENT_GATEWAY', 'fake'),
        'messaging' => env('MESSAGING_CHANNEL', 'fake'),
        'whatsapp' => env('WHATSAPP_CLOUD', 'fake'),
        'reviews' => env('REVIEWS_PROVIDER', 'fake'),
        'fx' => env('FX_RATE_PROVIDER', env('APP_ENV') === 'production' ? 'live' : 'fake'),
        'antivirus' => env('ANTIVIRUS_PROVIDER', 'fake'),
        'push' => env('PUSH_PROVIDER', 'fake'),
        'sales_ai' => env('APP_ENV') === 'testing' ? 'fake' : 'openai',
        'ota' => env('OTA_PROVIDER', 'fake'),
        'site_content_ai' => env('APP_ENV') === 'testing' ? 'fake' : 'openai',
        'landing_chat' => env('APP_ENV') === 'testing' ? 'fake' : 'openai',
        'help_ai' => env('APP_ENV') === 'testing' ? 'fake' : 'openai',
        'accounting' => env('ACCOUNTING_PROVIDER', 'fake'),
        'travel_inventory' => env('TRAVEL_INVENTORY_PROVIDER', 'fake'),
        'ruc' => env('RUC_LOOKUP_PROVIDER', 'fake'),
        'google_signup' => env('GOOGLE_SIGNUP_PROVIDER', env('APP_ENV') === 'production' ? 'google' : 'fake'),
        'checkout' => env('PLATFORM_CHECKOUT_PROVIDER', 'fake'),
        'domains' => env('DOMAIN_PROVISIONER', 'fake'),
        'tracking' => env('TRACKING_PROVIDER', 'fake'),
        'dns' => env('DNS_RESOLVER', 'dns'),
        'leaked_passwords' => env('LEAKED_PASSWORDS', 'hibp'),
        'site_probe' => env('SITE_PROBE', 'http'),
        'ses_events' => env('SES_EVENTS_VERIFIER', 'fake'),
    ],

    'require_real' => env('INTEGRATIONS_REQUIRE_REAL'),

    'screens' => [
        'sales_ai' => ['/asistente'],
        'catalog_import' => ['/catalogo/importar'],
        'site_content_ai' => ['/canales/contenido-ia'],
        'ota' => ['/canales/ota'],
        'reviews' => ['/canales/resenas'],
        'accounting' => ['/finanzas/exportacion-contable'],
    ],

    'retry' => [
        'max_attempts' => 5,
        'base_seconds' => 60,
        'jitter_pct' => 20,
    ],
];
