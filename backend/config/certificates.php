<?php

declare(strict_types=1);

return [
    'directories' => [
        'letsencrypt' => 'https://acme-v02.api.letsencrypt.org/directory',
        'letsencrypt_staging' => 'https://acme-staging-v02.api.letsencrypt.org/directory',
    ],

    'challenge_dir' => env('ACME_CHALLENGE_DIR') ?: storage_path('app/acme'),

    'certificates_dir' => env('CERTIFICATES_DIR') ?: storage_path('app/certificados'),

    'poll_attempts' => (int) env('ACME_POLL_ATTEMPTS', 20),

    'poll_seconds' => (int) env('ACME_POLL_SECONDS', 2),

    'probe_host' => env('CERTIFICATES_PROBE_HOST', ''),
];
