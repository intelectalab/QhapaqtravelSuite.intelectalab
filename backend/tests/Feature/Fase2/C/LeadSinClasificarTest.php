<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function fase2cLeadMinimo(array $extra = []): string
{
    return (string) test()->postJson('/api/v1/crm/leads', [
        'given_names' => 'Rosa',
        'paternal_surname' => 'Llanos',
        'phone' => '9'.random_int(10000000, 99999999),
        ...$extra,
    ], critical())->assertCreated()->json('data.code');
}

if (! function_exists('fase2cAuditado')) {
    function fase2cAuditado(string $entity, string $id, string $action): bool
    {
        return withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', $entity)->where('entity_id', $id)->where('action', $action)->exists());
    }
}

function fase2cBant(int $version, array $extra = []): array
{
    return ['budget' => 25, 'authority' => 18, 'need' => 18, 'timeline' => 10, 'mark_qualified' => true, 'lock_version' => $version, ...$extra];
}

it('registra un lead solo con nombre y teléfono y queda marcado como sin clasificar', function () {
    actingAsSeed('U01');
    $code = fase2cLeadMinimo();
    $row = rowOf('crm_leads', $code);

    expect([$row->channel_code, $row->source_code, $row->interest_code])->toBe(['sin_clasificar', 'sin_clasificar', 'sin_clasificar'])
        ->and($row->phone_norm)->toStartWith('+51');

    $this->getJson("/api/v1/crm/leads/{$code}")->assertOk()
        ->assertJsonPath('data.unclassified', ['channel', 'source', 'interest'])
        ->assertJsonPath('data.channel', 'Sin clasificar')
        ->assertJsonPath('data.source', 'Sin clasificar')
        ->assertJsonPath('data.interest', 'Sin clasificar');

    $leads = collect($this->getJson('/api/v1/crm/leads')->assertOk()->json('data'));
    expect($leads->firstWhere('code', $code)['unclassified'])->toBe(['channel', 'source', 'interest'])
        ->and($leads->first(fn (array $lead): bool => $lead['codes']['channel'] !== 'sin_clasificar' && $lead['codes']['source'] !== 'sin_clasificar' && $lead['codes']['interest'] !== 'sin_clasificar')['unclassified'])->toBe([]);
});

it('un lead con datos incompletos se marca solo en lo que falta', function () {
    actingAsSeed('U01');
    $code = fase2cLeadMinimo(['channel' => 'whatsapp']);

    $this->getJson("/api/v1/crm/leads/{$code}")->assertOk()->assertJsonPath('data.unclassified', ['source', 'interest'])->assertJsonPath('data.channel', 'WhatsApp');
});

it('un valor que no está en el catálogo sigue rechazándose', function () {
    actingAsSeed('U01');

    expect($this->postJson('/api/v1/crm/leads', ['name' => 'Paloma Mensajera', 'phone' => '987111222', 'channel' => 'paloma'], critical()))
        ->toBeApiError(422, 'CRM-BR-01');
});

it('no se puede calificar un lead hasta completar canal, fuente e interés', function () {
    actingAsSeed('U01');
    $code = fase2cLeadMinimo(['owner_id' => seedUser('U03')->id]);
    $version = (int) rowOf('crm_leads', $code)->lock_version;

    expect($this->postJson("/api/v1/crm/leads/{$code}/qualify", fase2cBant($version), critical($version)))->toBeApiError(409, 'LEAD_UNCLASSIFIED');
    expect($this->postJson("/api/v1/crm/leads/{$code}/status", ['status' => 'calificado', 'lock_version' => $version], critical($version)))->toBeApiError(409, 'LEAD_UNCLASSIFIED');
    expect($this->postJson("/api/v1/crm/leads/{$code}/qualify", fase2cBant($version, ['channel' => 'telefono']), critical($version)))->toBeApiError(409, 'LEAD_UNCLASSIFIED');
    expect(rowOf('crm_leads', $code)->status)->toBe('nuevo');

    $this->postJson("/api/v1/crm/leads/{$code}/qualify", fase2cBant($version, ['channel' => 'telefono', 'source' => 'llamada_entrante', 'interest' => 'paquete']), critical($version))
        ->assertOk()->assertJsonPath('data.status', 'calificado')->assertJsonPath('data.unclassified', []);

    $row = rowOf('crm_leads', $code);
    expect([$row->channel_code, $row->source_code, $row->interest_code])->toBe(['telefono', 'llamada_entrante', 'paquete'])
        ->and(fase2cAuditado('Lead', $code, 'clasificar'))->toBeTrue();
});

it('al editarlo se clasifica y entonces sí se califica', function () {
    actingAsSeed('U01');
    $code = fase2cLeadMinimo(['owner_id' => seedUser('U03')->id]);
    $row = rowOf('crm_leads', $code);

    $this->patchJson("/api/v1/crm/leads/{$code}", ['name' => $row->full_name, 'phone' => $row->phone, 'channel' => 'web', 'source' => 'formulario_web', 'interest' => 'tour', 'lock_version' => (int) $row->lock_version], critical((int) $row->lock_version))
        ->assertOk()->assertJsonPath('data.unclassified', []);

    $version = (int) rowOf('crm_leads', $code)->lock_version;
    $this->postJson("/api/v1/crm/leads/{$code}/qualify", fase2cBant($version), critical($version))->assertOk()->assertJsonPath('data.status', 'calificado');
});

it('la fusión con un ingreso clasificado completa lo que faltaba', function () {
    actingAsSeed('U01');
    $email = 'fusion.'.Str::lower(Str::random(8)).'@prueba.pe';
    $code = fase2cLeadMinimo(['email' => $email]);

    $this->postJson('/api/v1/crm/leads', ['name' => 'Rosa Llanos', 'email' => $email, 'channel' => 'web', 'source' => 'formulario_web', 'interest' => 'tour', 'duplicate_resolution' => 'merge', 'merge_into' => $code], critical())
        ->assertCreated()->assertJsonPath('data.code', $code);

    $row = rowOf('crm_leads', $code);
    expect([$row->channel_code, $row->source_code, $row->interest_code])->toBe(['web', 'formulario_web', 'tour']);
});

it('con la captura completa la agencia vuelve a exigir canal, fuente e interés', function () {
    actingAsSeed('U01');
    $this->putJson('/api/v1/crm/lead-settings', ['capture_mode' => 'completo'], critical())->assertOk()->assertJsonPath('data.values.capture_mode', 'completo');

    $this->postJson('/api/v1/crm/leads', ['name' => 'Sin Clasificar', 'phone' => '987654321'], critical())
        ->assertStatus(422)->assertJsonValidationErrors(['channel', 'source', 'interest']);

    expect(fase2cAuditado('Configuración', 'crm_leads.capture_mode', 'actualizar'))->toBeTrue();
});

it('los reportes y la lista de contactos siguen funcionando con leads sin clasificar', function () {
    actingAsSeed('U01');
    fase2cLeadMinimo();

    $report = $this->getJson('/api/v1/reports/comercial')->assertOk();
    expect(json_encode($report->json(), JSON_UNESCAPED_UNICODE))->not->toContain('sin_clasificar');

    $this->getJson('/api/v1/dashboard/home')->assertOk();

    $labels = withinTenant(tenantA(), fn () => DB::table('crm_catalog_items')->where('code', 'sin_clasificar')->pluck('label', 'kind')->all());
    expect($labels)->toMatchArray(['lead_channel' => 'Sin clasificar', 'lead_source' => 'Sin clasificar', 'lead_interest' => 'Sin clasificar']);
});

it('las agencias nuevas nacen con el valor sin clasificar en los tres catálogos', function () {
    $counts = withinTenant(tenantB(), fn () => DB::table('crm_catalog_items')->where('code', 'sin_clasificar')->count());

    expect($counts)->toBe(3);
});
