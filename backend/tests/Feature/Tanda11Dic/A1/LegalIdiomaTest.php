<?php

use Illuminate\Support\Facades\DB;

it('los textos legales generados salen en el idioma del sitio y conservan las políticas de la agencia', function () {
    $spanish = $this->getJson('/api/v1/public/pages/privacidad', siteOf())->assertOk()->json('data');
    $english = $this->getJson('/api/v1/public/pages/privacidad', siteOf(extra: ['X-Site-Locale' => 'en']))->assertOk()->json('data');
    $cookies = $this->getJson('/api/v1/public/pages/cookies?locale=en', siteOf())->assertOk()->json('data');
    $terms = $this->getJson('/api/v1/public/pages/terminos', siteOf(extra: ['X-Site-Locale' => 'en']))->assertOk()->json('data');
    $policies = withinTenant(tenantA(), fn () => json_decode((string) DB::table('sys_settings')->where('section', 'policies')->value('values'), true));

    expect($spanish['title'])->toBe('Política de privacidad')
        ->and($spanish['body'])->toContain('Ley N.° 29733')
        ->and($english['source'])->toBe('agency')
        ->and($english['title'])->toBe('Privacy policy')
        ->and($english['seo']['title'])->toBe('Privacy policy')
        ->and($english['body'])->toContain("Peru's Personal Data Protection Law 29733")
        ->and($english['body'])->not->toContain('Qué datos usamos')
        ->and($cookies['title'])->toBe('Cookie policy')
        ->and($cookies['body'])->toContain('technical cookies')
        ->and($terms['title'])->toBe('Terms and conditions')
        ->and($terms['body'])->toContain('## Cancellations')
        ->and($terms['body'])->toContain($policies['cancel_text'])
        ->and($terms['body'])->toContain("{$policies['advance_pct']} % deposit")
        ->and($terms['body'])->toContain('The agency writes its own policy texts in Spanish');
});

it('un idioma que el sitio no ofrece cae al español', function () {
    $page = $this->getJson('/api/v1/public/pages/cookies', siteOf(extra: ['X-Site-Locale' => 'fr']))->assertOk()->json('data');

    expect($page['title'])->toBe('Política de cookies')
        ->and($page['body'])->toContain('cookies técnicas');
});
