<?php

use App\Jobs\LeadResponseSla;
use Illuminate\Support\Facades\DB;

if (! function_exists('fase2cAuditado')) {
    function fase2cAuditado(string $entity, string $id, string $action): bool
    {
        return withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', $entity)->where('entity_id', $id)->where('action', $action)->exists());
    }
}

function fase2cLeadConReloj(?string $owner, int $createdAgo, ?int $assignedAgo = null, string $channel = 'web', ?int $contactAgo = null): string
{
    $code = (string) test()->postJson('/api/v1/crm/leads', [
        'given_names' => 'Inés',
        'paternal_surname' => 'Cárdenas',
        'phone' => '9'.random_int(10000000, 99999999),
        'channel' => $channel,
        'owner_id' => $owner ? seedUser($owner)->id : null,
    ], critical())->assertCreated()->json('data.code');

    withinTenant(tenantA(), fn () => DB::table('crm_leads')->where('code', $code)->update([
        'created_at' => now()->subMinutes($createdAgo),
        'assigned_at' => $owner ? now()->subMinutes($assignedAgo ?? $createdAgo) : null,
        'first_contact_at' => $contactAgo === null ? null : now()->subMinutes($contactAgo),
        'status' => $contactAgo === null ? 'nuevo' : 'contactado',
    ]));

    return $code;
}

function fase2cCorrerReloj(): void
{
    dispatch_sync((new LeadResponseSla)->forTenant((string) tenantA()->getKey()));
}

function fase2cAvisos(string $event, string $code): array
{
    return withinTenant(tenantA(), fn () => DB::table('notif_messages')->where('event_code', $event)->where('source_type', 'lead')->where('source_id', idOf('crm_leads', $code))
        ->pluck('recipient_user_id')->map(fn ($id) => (string) $id)->sort()->values()->all());
}

beforeEach(function () {
    lockScheduledJobs();
});

it('un lead sin despachar más allá del plazo avisa una sola vez a la coordinación', function () {
    actingAsSeed('U01');
    $late = fase2cLeadConReloj(null, 90);
    $fresh = fase2cLeadConReloj(null, 30);

    fase2cCorrerReloj();
    fase2cCorrerReloj();

    $managers = [(string) seedUser('U01')->id, (string) seedUser('U02')->id];
    expect(fase2cAvisos('lead.despacho_vencido', $late))->toContain(...$managers)->toHaveCount(count(array_unique(fase2cAvisos('lead.despacho_vencido', $late))))
        ->and(fase2cAvisos('lead.despacho_vencido', $fresh))->toBe([]);

    $this->getJson("/api/v1/crm/leads/{$late}")->assertOk()
        ->assertJsonPath('data.response_clock.stage', 'despacho')
        ->assertJsonPath('data.response_clock.minutes', 60)
        ->assertJsonPath('data.response_clock.late', true);
});

it('un lead asignado sin contacto avisa al asesor y, al doble del plazo, a su jefe', function () {
    actingAsSeed('U01');
    $owner = (string) seedUser('U03')->id;
    $late = fase2cLeadConReloj('U03', 200, 150);
    $doubled = fase2cLeadConReloj('U03', 300, 250);

    fase2cCorrerReloj();

    expect(fase2cAvisos('lead.primera_respuesta_vencida', $late))->toBe([$owner])
        ->and(fase2cAvisos('lead.primera_respuesta_escalada', $late))->toBe([])
        ->and(fase2cAvisos('lead.primera_respuesta_vencida', $doubled))->toBe([$owner])
        ->and(fase2cAvisos('lead.primera_respuesta_escalada', $doubled))->not->toBeEmpty()->not->toContain($owner)
        ->and(fase2cAvisos('lead.despacho_vencido', $late))->toBe([]);

    $this->getJson("/api/v1/crm/leads/{$doubled}")->assertOk()->assertJsonPath('data.response_clock.stage', 'respuesta')->assertJsonPath('data.response_clock.escalated', true);
});

it('el reloj se detiene con el primer contacto registrado', function () {
    actingAsSeed('U01');
    $code = fase2cLeadConReloj('U03', 200, 150);

    $this->postJson('/api/v1/crm/activities', ['kind' => 'registrada', 'type' => 'llamada', 'result' => 'Contestó y pidió la cotización.', 'related_type' => 'lead', 'related_code' => $code, 'ago_minutes' => 30], critical())->assertCreated();
    fase2cCorrerReloj();

    expect(fase2cAvisos('lead.primera_respuesta_vencida', $code))->toBe([]);
    $this->getJson("/api/v1/crm/leads/{$code}")->assertOk()->assertJsonPath('data.response_clock', null)->assertJsonPath('data.status', 'contactado');
});

it('el plazo se afina por canal', function () {
    actingAsSeed('U01');
    $version = $this->getJson('/api/v1/crm/lead-settings')->assertOk()->json('data.lock_version');
    $this->putJson('/api/v1/crm/lead-settings', ['channel_minutes' => ['whatsapp' => 15], 'lock_version' => $version], critical())
        ->assertOk()->assertJsonPath('data.values.channel_minutes', ['whatsapp' => 15]);

    $whatsapp = fase2cLeadConReloj('U03', 20, 20, 'whatsapp');
    $web = fase2cLeadConReloj('U03', 20, 20, 'web');
    fase2cCorrerReloj();

    expect(fase2cAvisos('lead.primera_respuesta_vencida', $whatsapp))->toBe([(string) seedUser('U03')->id])
        ->and(fase2cAvisos('lead.primera_respuesta_vencida', $web))->toBe([]);
    $this->getJson("/api/v1/crm/leads/{$whatsapp}")->assertJsonPath('data.response_clock.minutes', 15);
    $this->getJson("/api/v1/crm/leads/{$web}")->assertJsonPath('data.response_clock.minutes', 120)->assertJsonPath('data.response_clock.late', false);

    expect($this->putJson('/api/v1/crm/lead-settings', ['channel_minutes' => ['paloma' => 15]], critical()))->toBeApiError(422, 'CRM-BR-01');
    expect($this->putJson('/api/v1/crm/lead-settings', ['channel_minutes' => ['whatsapp' => 15]], critical()))->toBeApiError(422, 'CFG-BR-01');
    expect($this->putJson('/api/v1/crm/lead-settings', ['response_minutes' => 90, 'lock_version' => $version], critical()))->toBeApiError(409, 'VERSION_CONFLICT');
});

it('con los avisos apagados no se avisa, pero el reloj se sigue viendo', function () {
    actingAsSeed('U01');
    $this->putJson('/api/v1/crm/lead-settings', ['sla_enabled' => false], critical())->assertOk();
    $code = fase2cLeadConReloj(null, 300);

    fase2cCorrerReloj();

    expect(fase2cAvisos('lead.despacho_vencido', $code))->toBe([]);
    $this->getJson("/api/v1/crm/leads/{$code}")->assertJsonPath('data.response_clock.late', true);
});

it('mide la mediana de primera respuesta por asesor y por canal', function () {
    actingAsSeed('U01');
    withinTenant(tenantA(), fn () => DB::table('crm_leads')->where('created_at', '>=', now()->subDays(8))->update(['created_at' => now()->subDays(120)]));
    fase2cLeadConReloj('U03', 30, 10, 'web', 0);
    fase2cLeadConReloj('U03', 50, 30, 'whatsapp', 0);
    fase2cLeadConReloj('U04', 80, 60, 'web', 0);
    fase2cLeadConReloj('U04', 80, 60, 'web');

    $data = $this->getJson('/api/v1/crm/lead-response-times?days=7')->assertOk()->json('data');

    expect($data['response'])->toEqual(['median_minutes' => 30.0, 'count' => 3])
        ->and($data['dispatch'])->toEqual(['median_minutes' => 20.0, 'count' => 4])
        ->and(collect($data['by_advisor'])->mapWithKeys(fn (array $row) => [$row['id'] => [$row['median_minutes'], $row['count']]])->all())
        ->toEqual([(string) seedUser('U03')->id => [20.0, 2], (string) seedUser('U04')->id => [60.0, 1]])
        ->and(collect($data['by_channel'])->mapWithKeys(fn (array $row) => [$row['label'] => [$row['median_minutes'], $row['count']]])->all())
        ->toEqual(['WhatsApp' => [30.0, 1], 'Web' => [35.0, 2]]);

    actingAsSeed('U03');
    $own = $this->getJson('/api/v1/crm/lead-response-times?days=7')->assertOk()->json('data');
    expect(collect($own['by_advisor'])->pluck('id')->all())->toBe([(string) seedUser('U03')->id])
        ->and($own['response']['count'])->toBe(2);

    $this->getJson('/api/v1/crm/lead-response-times?days=15')->assertStatus(422);
});

it('ventas ve los ajustes pero solo la coordinación los cambia', function () {
    actingAsSeed('U03');
    $this->getJson('/api/v1/crm/lead-settings')->assertOk()->assertJsonPath('data.can.manage', false)->assertJsonPath('data.values.response_minutes', 120);

    $this->putJson('/api/v1/crm/lead-settings', ['response_minutes' => 30], critical())
        ->assertForbidden()->assertJsonPath('required_permissions', ['crm.records.reassign']);

    actingAsSeed('U02');
    $this->putJson('/api/v1/crm/lead-settings', ['response_minutes' => 30, 'escalate' => false], critical())->assertOk()->assertJsonPath('data.values.response_minutes', 30)->assertJsonPath('data.values.escalate', false);
    expect(fase2cAuditado('Configuración', 'crm_leads.response_minutes', 'actualizar'))->toBeTrue();
});
