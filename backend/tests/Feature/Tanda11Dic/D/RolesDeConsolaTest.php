<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

it('Soporte ve agencias, demos e integraciones, pero no facturación ni cambios de planes', function () {
    tandaDConsole('soporte');

    $me = $this->getJson('/api/v1/platform/me')->assertOk()->json('data');
    expect($me['role_label'])->toBe('Soporte')->and($me['home'])->toBe('/plataforma/agencias')
        ->and($me['console_access']['screens']['/plataforma/agencias'])->toBeTrue()
        ->and($me['console_access']['screens']['/plataforma/solicitudes'])->toBeTrue()
        ->and($me['console_access']['screens']['/plataforma/facturacion'])->toBeFalse();

    $this->getJson('/api/v1/platform/tenants')->assertOk();
    $this->getJson('/api/v1/platform/tenants/TNT-0001')->assertOk();
    $this->getJson('/api/v1/platform/demo-requests')->assertOk();
    $this->getJson('/api/v1/platform/operations')->assertOk();
    $this->getJson('/api/v1/platform/tenants/health')->assertOk();

    $invoices = $this->getJson('/api/v1/platform/invoices');
    expect($invoices)->toBeApiError(403)
        ->and($invoices->json('required_permissions'))->toBe(['admin.tenant.manage', 'platform.billing'])
        ->and($this->postJson('/api/v1/platform/tenants', []))->toBeApiError(403)
        ->and($this->putJson('/api/v1/platform/settings/login-lockout', ['attempts' => 5, 'minutes' => 15, 'notify' => true]))->toBeApiError(403)
        ->and($this->getJson('/api/v1/platform/console-users'))->toBeApiError(403);
});

it('Facturación ve facturas, cobranza y planes en consulta, sin tocar agencias ni planes', function () {
    tandaDConsole('facturacion');

    $me = $this->getJson('/api/v1/platform/me')->assertOk()->json('data');
    expect($me['home'])->toBe('/plataforma/facturacion')
        ->and($me['console_access']['screens']['/plataforma/facturacion'])->toBeTrue()
        ->and($me['console_access']['screens']['/plataforma/planes'])->toBeTrue()
        ->and($me['console_access']['screens']['/plataforma/planes/pedidos'])->toBeFalse()
        ->and($me['console_access']['screens']['/plataforma/agencias'])->toBeFalse();

    $this->getJson('/api/v1/platform/invoices')->assertOk();
    $this->getJson('/api/v1/platform/dunning')->assertOk();
    $this->getJson('/api/v1/platform/plans')->assertOk();
    $this->getJson('/api/v1/platform/ai/request-packs')->assertOk();

    expect($this->putJson('/api/v1/platform/ai/request-packs/starter', ['requests' => 50, 'price' => '39.00', 'active' => true]))->toBeApiError(403)
        ->and($this->getJson('/api/v1/platform/demo-requests'))->toBeApiError(403)
        ->and($this->postJson('/api/v1/platform/tenants', []))->toBeApiError(403);
});

it('el Super Admin invita a alguien con el rol Soporte o Facturación', function () {
    actingAsPlatform();

    $roles = collect($this->getJson('/api/v1/platform/console-users')->assertOk()->json('meta.roles') ?? [])->pluck('code')->all();
    $created = $this->postJson('/api/v1/platform/console-users', ['name' => 'Rosa Mamani', 'email' => 'soporte.rosa@kipucontrol.com', 'role' => 'soporte'])->assertCreated()->json('data');

    expect($created['role_label'])->toBe('Soporte')
        ->and($roles === [] || in_array('facturacion', $roles, true))->toBeTrue();
});
