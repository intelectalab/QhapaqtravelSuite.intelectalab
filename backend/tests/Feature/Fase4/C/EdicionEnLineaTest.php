<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function f4cLead(?string $owner = 'U03', array $extra = []): string
{
    return (string) test()->postJson('/api/v1/crm/leads', [
        'given_names' => 'Rosa',
        'paternal_surname' => 'Quispe',
        'phone' => '9'.random_int(10000000, 99999999),
        ...($owner ? ['owner_id' => seedUser($owner)->id] : []),
        ...$extra,
    ], critical())->assertCreated()->json('data.code');
}

function f4cVersion(string $code): int
{
    return (int) rowOf('crm_leads', $code)->lock_version;
}

function f4cOtroAsesor(string $except): array
{
    return collect(test()->getJson('/api/v1/crm/advisors')->assertOk()->json('data'))->first(fn (array $advisor) => $advisor['id'] !== $except);
}

it('edita en línea pasajeros, fecha de viaje y estado con la versión del lead', function () {
    actingAsSeed('U01');
    $code = f4cLead();
    $travel = Carbon::now('America/Lima')->addDays(20)->toDateString();

    $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'pax', 'value' => 8], critical(f4cVersion($code)))->assertOk()->assertJsonPath('data.pax', 8);
    $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'travel_date', 'value' => $travel], critical(f4cVersion($code)))->assertOk()->assertJsonPath('data.travel_date', $travel);
    $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'status', 'value' => 'contactado'], critical(f4cVersion($code)))->assertOk()->assertJsonPath('data.status', 'contactado');

    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Lead')->where('entity_id', $code)->where('action', 'editar')->where('after_value', 'Pasajeros: 8')->exists()))->toBeTrue();
    expect($this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'travel_date', 'value' => '2020-01-01'], critical(f4cVersion($code))))->toBeApiError(422, 'CRM-BR-05');
    expect($this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'notes', 'value' => 'x'], critical(f4cVersion($code))))->toBeApiError(422);
});

it('al cambiar el responsable en línea las actividades pendientes pasan al nuevo asesor', function () {
    actingAsSeed('U01');
    $code = f4cLead();
    $this->postJson('/api/v1/crm/activities', ['type' => 'llamada', 'subject' => 'Llamar a Rosa', 'related_type' => 'lead', 'related_code' => $code, 'owner_id' => seedUser('U03')->id, 'due_at' => now()->addDay()->toIso8601String()], critical())->assertCreated();
    $next = f4cOtroAsesor((string) seedUser('U03')->id);

    $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'owner_id', 'value' => $next['id']], critical(f4cVersion($code)))
        ->assertOk()->assertJsonPath('data.owner_id', $next['id'])->assertJsonPath('meta.moved_activities', 1);

    $owners = withinTenant(tenantA(), fn () => DB::table('crm_activities')->where('related_type', 'lead')->where('related_id', rowOf('crm_leads', $code)->id)->pluck('owner_id')->unique()->values()->all());
    expect($owners)->toBe([$next['id']]);
});

it('un cambio concurrente dice quién quedó asignado en lugar de un error de versión', function () {
    actingAsSeed('U01');
    $code = f4cLead();
    $stale = f4cVersion($code);
    $next = f4cOtroAsesor((string) seedUser('U03')->id);
    $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'owner_id', 'value' => $next['id']], critical($stale))->assertOk();

    $response = $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'owner_id', 'value' => (string) seedUser('U03')->id], critical($stale));

    expect($response)->toBeApiError(409, 'LEAD_FIELD_CHANGED');
    expect($response->json('message'))->toContain($next['name'])
        ->and($response->json('details.current.value'))->toBe($next['id'])
        ->and($response->json('details.current.label'))->toBe($next['name'])
        ->and($response->json('details.lock_version'))->toBe(f4cVersion($code));

    $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'owner_id', 'value' => (string) seedUser('U03')->id], critical((int) $response->json('details.lock_version')))->assertOk();
});

it('sin versión no se edita y ventas no reasigna en línea', function () {
    actingAsSeed('U01');
    $code = f4cLead();

    expect($this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'pax', 'value' => 3], critical()))->toBeApiError(428, 'LOCK_REQUIRED');

    actingAsSeed('U03');
    $response = $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'owner_id', 'value' => (string) seedUser('U01')->id], critical(f4cVersion($code)));
    expect($response)->toBeApiError(403);
    expect($response->json('required_permissions'))->toContain('crm.records.reassign');
    $this->patchJson("/api/v1/crm/leads/{$code}/inline", ['field' => 'pax', 'value' => 3], critical(f4cVersion($code)))->assertOk()->assertJsonPath('data.pax', 3);
});
