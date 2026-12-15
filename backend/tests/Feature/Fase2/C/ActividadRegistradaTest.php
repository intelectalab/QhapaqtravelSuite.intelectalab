<?php

use App\Jobs\RemindCrmActivities;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

if (! function_exists('fase2cAuditado')) {
    function fase2cAuditado(string $entity, string $id, string $action): bool
    {
        return withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', $entity)->where('entity_id', $id)->where('action', $action)->exists());
    }
}

function fase2cLeadDe(string $owner): string
{
    return (string) test()->postJson('/api/v1/crm/leads', [
        'given_names' => 'Hugo',
        'paternal_surname' => 'Zevallos',
        'phone' => '9'.random_int(10000000, 99999999),
        'owner_id' => seedUser($owner)->id,
    ], critical())->assertCreated()->json('data.code');
}

it('registra en un paso una llamada que ocurrió hace dos horas, sin elegir fecha', function () {
    actingAsSeed('U01');
    $code = fase2cLeadDe('U03');

    $activity = $this->postJson('/api/v1/crm/activities', [
        'kind' => 'registrada',
        'type' => 'llamada',
        'result' => 'Lo llamé, quedó en pensarlo.',
        'related_type' => 'lead',
        'related_code' => $code,
        'ago_minutes' => 120,
    ], critical())->assertCreated()->assertJsonPath('data.kind', 'registrada')->json('data.code');

    $row = rowOf('crm_activities', $activity);
    expect($row->kind)->toBe('registrada')
        ->and($row->status)->toBe('completada')
        ->and($row->result)->toBe('Lo llamé, quedó en pensarlo.')
        ->and($row->subject)->toBe('Llamada con Hugo Zevallos')
        ->and(abs(Carbon::parse($row->due_at)->diffInMinutes(now()->subMinutes(120))))->toBeLessThan(2)
        ->and($row->completed_at)->toBe($row->due_at);

    $timeline = collect($this->getJson("/api/v1/crm/leads/{$code}")->assertOk()->json('data.activities'))->firstWhere('code', $activity);
    expect($timeline)->toMatchArray(['kind' => 'registrada', 'status' => 'completada', 'bucket' => 'done', 'result' => 'Lo llamé, quedó en pensarlo.']);

    $lead = rowOf('crm_leads', $code);
    expect($lead->status)->toBe('contactado')
        ->and(Carbon::parse($lead->first_contact_at)->equalTo(Carbon::parse($row->due_at)))->toBeTrue()
        ->and(fase2cAuditado('Actividad', $activity, 'registrar'))->toBeTrue();
});

it('una actividad registrada no genera recordatorio ni aparece como pendiente', function () {
    lockScheduledJobs();
    $user = actingAsSeed('U01');
    $code = fase2cLeadDe('U03');
    $activity = $this->postJson('/api/v1/crm/activities', ['kind' => 'registrada', 'type' => 'whatsapp', 'result' => 'Pidió fechas para julio.', 'related_type' => 'lead', 'related_code' => $code, 'ago_minutes' => 600], critical())
        ->assertCreated()->json('data.code');

    dispatch_sync((new RemindCrmActivities)->forTenant((string) tenantA()->getKey()));

    expect(rowOf('crm_activities', $activity)->status)->toBe('completada');
    $agenda = collect($this->getJson('/api/v1/crm/activities')->assertOk()->json('data.items'));
    expect($agenda->where('status', '!=', 'completada')->pluck('code'))->not->toContain($activity)
        ->and(withinTenant(tenantA(), fn () => DB::table('crm_activities')->whereIn('status', ['pendiente', 'vencida'])->where('code', $activity)->exists()))->toBeFalse()
        ->and($user->getKey())->not->toBeNull();
});

it('lo que se registra no puede ser futuro ni de hace más de 30 días', function () {
    actingAsSeed('U01');
    $code = fase2cLeadDe('U03');
    $base = ['kind' => 'registrada', 'type' => 'llamada', 'result' => 'Sin respuesta.', 'related_type' => 'lead', 'related_code' => $code];

    expect($this->postJson('/api/v1/crm/activities', [...$base, 'occurred_at' => now()->addHours(3)->toIso8601String()], critical()))->toBeApiError(422, 'OCCURRED_IN_FUTURE');
    expect($this->postJson('/api/v1/crm/activities', [...$base, 'occurred_at' => now()->subDays(40)->toIso8601String()], critical()))->toBeApiError(422, 'OCCURRED_TOO_OLD');
    $this->postJson('/api/v1/crm/activities', [...$base, 'result' => ''], critical())->assertStatus(422)->assertJsonValidationErrors('result');
    expect(rowOf('crm_leads', $code)->first_contact_at)->toBeNull();
});

it('la actividad programada sigue igual y puede encadenarse a la registrada', function () {
    actingAsSeed('U01');
    $code = fase2cLeadDe('U03');
    $logged = $this->postJson('/api/v1/crm/activities', ['kind' => 'registrada', 'type' => 'llamada', 'result' => 'Quedó en pensarlo.', 'related_type' => 'lead', 'related_code' => $code], critical())
        ->assertCreated()->json('data.code');

    $this->postJson('/api/v1/crm/activities', ['type' => 'llamada', 'subject' => 'Volver a llamar', 'related_type' => 'lead', 'related_code' => $code], critical())
        ->assertStatus(422)->assertJsonValidationErrors('due_at');
    expect($this->postJson('/api/v1/crm/activities', ['type' => 'llamada', 'subject' => 'Volver a llamar', 'related_type' => 'lead', 'related_code' => $code, 'due_at' => now()->subHour()->toIso8601String()], critical()))
        ->toBeApiError(422, 'DUE_IN_PAST');

    $next = $this->postJson('/api/v1/crm/activities', ['type' => 'llamada', 'subject' => 'Volver a llamar', 'related_type' => 'lead', 'related_code' => $code, 'due_at' => now()->addDay()->toIso8601String(), 'previous_code' => $logged], critical())
        ->assertCreated()->assertJsonPath('data.kind', 'programada')->json('data.code');

    $row = rowOf('crm_activities', $next);
    expect($row->kind)->toBe('programada')->and($row->status)->toBe('pendiente')->and($row->previous_activity_id)->toBe(idOf('crm_activities', $logged));
});

it('una actividad que no es de contacto no marca el primer contacto del lead', function () {
    actingAsSeed('U01');
    $code = fase2cLeadDe('U03');
    $this->postJson('/api/v1/crm/activities', ['kind' => 'registrada', 'type' => 'tarea', 'result' => 'Armé la propuesta.', 'related_type' => 'lead', 'related_code' => $code], critical())->assertCreated();

    expect(rowOf('crm_leads', $code))->status->toBe('nuevo')->first_contact_at->toBeNull();
});
