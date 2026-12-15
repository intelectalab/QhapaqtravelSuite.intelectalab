<?php

use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Platform\Support\ProductName;
use Illuminate\Support\Facades\DB;

it('el nombre del producto empieza en KipuControl, se cambia desde la consola, se publica y queda auditado', function () {
    $brand = $this->getJson('/api/v1/public/software/brand')->assertOk()->json('data');

    expect($brand)->toMatchArray(['name' => 'KipuControl', 'initials' => 'KC', 'assistant' => 'Kipu']);

    actingAsPlatform();

    expect($this->getJson('/api/v1/platform/branding')->json('data.product.name'))->toBe('KipuControl')
        ->and($this->getJson('/api/v1/platform/branding')->json('data.agency.initials'))->toBe('KC');

    $this->putJson('/api/v1/platform/branding/product', ['name' => 'Ruta Norte', 'legal_name' => 'Ruta Norte Software S.A.C.', 'assistant' => 'Nina'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Ruta Norte')
        ->assertJsonPath('data.initials', 'RN')
        ->assertJsonPath('data.legal_name', 'Ruta Norte Software S.A.C.')
        ->assertJsonPath('meta.changed', ['name', 'legal_name', 'assistant']);

    expect($this->getJson('/api/v1/public/software/brand')->json('data'))->toMatchArray(['name' => 'Ruta Norte', 'assistant' => 'Nina'])
        ->and(DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where(['entity' => 'Personalización de plataforma', 'entity_id' => 'Nombre comercial'])->exists())->toBeTrue()
        ->and(json_encode($this->getJson('/api/v1/platform/branding')->json('data.history'), JSON_UNESCAPED_UNICODE))->toContain('Ruta Norte');

    $this->putJson('/api/v1/platform/branding/product', ['name' => 'Ruta Norte', 'legal_name' => 'Ruta Norte Software S.A.C.', 'assistant' => 'Nina'])->assertUnprocessable()->assertJsonPath('code', 'CFG-BR-01');
    $this->putJson('/api/v1/platform/branding/product', ['name' => '', 'assistant' => '!'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'assistant']);
});

it('los textos de la plataforma toman el nombre configurado y la razón social cae en el emisor', function () {
    actingAsPlatform();
    $this->putJson('/api/v1/platform/branding/product', ['name' => 'Viajora', 'legal_name' => '', 'assistant' => 'Kipu'])->assertOk();

    expect(ProductName::text('Bienvenido a {producto}, soy {asistente}'))->toBe('Bienvenido a Viajora, soy Kipu')
        ->and(ProductName::current()->legalName())->toBe(trim((string) app(PlatformSettings::class)->issuer()['name']) ?: 'Viajora S.A.C.')
        ->and(ProductName::initialsOf('Viajora'))->toBe('VI')
        ->and(ProductName::initialsOf('KipuControl'))->toBe('KC');
});
