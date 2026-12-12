<?php

use App\Domain\Inbox\Support\AttachmentAudit;
use App\Domain\Inbox\Support\MessageCipher;
use App\Jobs\RemindCrmActivities;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function e1Key(array $overrides = []): string
{
    $code = 'KEY-'.Str::upper(Str::random(5));
    withinTenant(tenantA(), fn () => DB::table('integration_api_keys')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => tenantA()->getKey(),
        'code' => $code,
        'name' => 'Motor de reservas',
        'environment' => 'live',
        'prefix' => 'qts_live_'.Str::lower(Str::random(4)),
        'last4' => 'wxyz',
        'token_hash' => hash('sha256', Str::random(40)),
        'scopes' => '{"crm:read"}',
        'status' => 'active',
        ...$overrides,
    ]));

    return $code;
}

function e1Audited(string $entityId, string $action): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', $entityId)->where('action', $action)->orderByDesc('occurred_at')->first());
}

it('editar una clave de API cambia nombre, permisos e IP permitidas y lo audita', function () {
    actingAsSeed('U01');
    $code = e1Key();

    $this->patchJson("/api/v1/integrations/api-keys/{$code}", ['name' => 'Motor de reservas web', 'scopes' => ['crm:read', 'quotes:read'], 'ips' => ['190.12.4.0/24']])->assertOk();
    $key = withinTenant(tenantA(), fn () => DB::table('integration_api_keys')->where('code', $code)->first());

    expect($key->name)->toBe('Motor de reservas web')
        ->and($key->scopes)->toContain('quotes:read')
        ->and(e1Audited($code, 'editar'))->not->toBeNull();
});

it('una clave revocada no se edita y Ventas no puede editar claves', function () {
    actingAsSeed('U01');
    $code = e1Key(['status' => 'revoked']);

    expect($this->patchJson("/api/v1/integrations/api-keys/{$code}", ['name' => 'Otra', 'scopes' => ['crm:read']]))->toBeApiError(422, 'API-BR-01');

    actingAsSeed('U03');
    expect($this->patchJson('/api/v1/integrations/api-keys/'.e1Key(), ['name' => 'Otra', 'scopes' => ['crm:read']]))->toBeApiError(403);
});

it('los ajustes nuevos se guardan, se auditan y vuelven con su valor por defecto', function () {
    actingAsSeed('U01');
    $sections = $this->getJson('/api/v1/settings')->assertOk()->json('data.sections');

    expect($sections['operations']['values']['rest_gap_mode'] ?? 'avisar')->toBe('avisar')
        ->and($sections['policies']['values']['converted_status'] ?? 'confirmada')->toBe('confirmada');

    e1Patch('operations', ['rest_gap_mode' => 'bloquear'])->assertOk();
    e1Patch('policies', ['converted_status' => 'pendiente_proveedor'])->assertOk();
    e1Patch('currency', ['foreign_zero_tax' => false])->assertOk();

    $values = withinTenant(tenantA(), fn () => DB::table('sys_settings')->pluck('values', 'section')->map(fn ($json) => json_decode((string) $json, true)));

    expect($values['operations']['rest_gap_mode'])->toBe('bloquear')
        ->and($values['policies']['converted_status'])->toBe('pendiente_proveedor')
        ->and($values['currency']['foreign_zero_tax'])->toBeFalse()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity_id', 'operations.rest_gap_mode')->exists()))->toBeTrue();

    expect(e1Patch('operations', ['rest_gap_mode' => 'nunca'])->status())->toBe(422)
        ->and(e1Patch('policies', ['converted_status' => 'cancelada'])->status())->toBe(422);
});

function e1Patch(string $section, array $changes): TestResponse
{
    $values = test()->getJson('/api/v1/settings')->json("data.sections.{$section}.values");
    $version = (int) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', $section)->value('lock_version'));

    return test()->patchJson("/api/v1/settings/{$section}", [...$values, ...$changes], ['If-Match' => (string) $version]);
}

it('decisión 11: la reserva convertida queda pendiente de proveedor solo si la agencia lo eligió y faltan servicios por confirmar', function () {
    Queue::fake();
    $quote = approvedQuote('COT-2026-00188');
    mergeTenantSetting('policies', ['converted_status' => 'pendiente_proveedor']);
    actingAsSeed('U03');

    $code = $this->postJson("/api/v1/quotes/{$quote->code}/convert", [], critical((int) $quote->lock_version, idem('e1conv')))->assertCreated()->json('data.code');
    $reservation = rowOf('booking_reservations', $code);
    $waiting = withinTenant(tenantA(), fn () => DB::table('booking_reservation_services')->where('reservation_id', $reservation->id)->where('is_required', true)->whereNotNull('provider_id')->whereIn('status', ['pendiente', 'solicitado'])->exists());

    expect($reservation->status)->toBe($waiting ? 'pendiente_proveedor' : 'confirmada');
});

it('decisión 11: por defecto la reserva convertida nace confirmada', function () {
    Queue::fake();
    $quote = approvedQuote('COT-2026-00188');
    actingAsSeed('U03');

    $code = $this->postJson("/api/v1/quotes/{$quote->code}/convert", [], critical((int) $quote->lock_version, idem('e1conv2')))->assertCreated()->json('data.code');

    expect(rowOf('booking_reservations', $code)->status)->toBe('confirmada');
});

it('duda 10: la reserva directa de un cliente no domiciliado va sin IGV y la agencia puede cobrarlo', function () {
    lockSeededBookings();
    Queue::fake();
    freezeBusinessToday();
    withKitSold('SAL-0403');
    actingAsSeed('U01');
    $client = withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('code', 'CLI-0003')->first(['id', 'country']));
    withinTenant(tenantA(), fn () => DB::table('crm_clients')->where('id', $client->id)->update(['country' => 'CL']));
    mergeTenantSetting('currency', ['price_with_tax' => false]);
    $body = ['client_id' => 'CLI-0003', 'product_id' => 'CUS-HUM-FD', 'departure_id' => departureRow('SAL-0403')->id, 'adt' => 2, 'chd' => 0, 'inf' => 0];

    $foreign = $this->postJson('/api/v1/reservations/availability-check', $body)->assertOk()->json('data');
    mergeTenantSetting('currency', ['foreign_zero_tax' => false]);
    $charged = $this->postJson('/api/v1/reservations/availability-check', $body)->assertOk()->json('data');

    expect($foreign['tax']['pct'])->toBe('0')
        ->and($foreign['tax']['tax'])->toBe('0.00')
        ->and($charged['tax']['pct'])->toBe('18')
        ->and(bccomp((string) $charged['total'], (string) $foreign['total'], 2))->toBe(1);
});

it('duda 3: la auditoría del adjunto guarda cantidad y tipo, no el nombre del archivo', function () {
    expect(AttachmentAudit::summary(['Pasaporte Rocío Valdivia.pdf']))->toBe('1 archivo (pdf)')
        ->and(AttachmentAudit::summary(['dni.JPG', 'voucher.pdf', 'foto.jpg']))->toBe('3 archivos (jpg, pdf)');
});

it('duda 2: la hoja de reclamación se guarda cifrada y el libro la muestra legible', function () {
    actingAsSeed('U01');
    $sede = (string) withinTenant(tenantA(), fn () => DB::table('iam_sedes')->where('name', 'Lima — Miraflores')->value('id'));

    $code = $this->postJson('/api/v1/crm/claim-book', [
        'sede_id' => $sede, 'type' => 'reclamo', 'consumer_name' => 'Rocío Valdivia Paz', 'consumer_doc_type' => 'DNI', 'consumer_doc_number' => '41553200',
        'consumer_email' => 'rocio.valdivia@correo.pe', 'consumer_phone' => '988 112 334', 'consumer_address' => 'Av. Larco 345, Miraflores',
        'good_kind' => 'Servicio', 'good_description' => 'City tour Lima colonial', 'good_amount' => 180, 'good_currency' => 'PEN',
        'detail' => 'El tour salió una hora tarde y no se visitó la Catedral.', 'request' => 'Devolución parcial del servicio.', 'email_consent' => true,
    ], critical())->assertCreated()->json('data.code');
    $row = rowOf('crm_cases', $code);

    expect(MessageCipher::sealed((string) $row->detail))->toBeTrue()
        ->and(MessageCipher::sealed((string) $row->subject))->toBeTrue()
        ->and((string) $row->detail)->not->toContain('Catedral')
        ->and(json_encode($row))->not->toContain('41553200');

    $claim = $this->getJson("/api/v1/crm/claim-book/{$code}")->assertOk()->json('data');
    expect($claim['detail'])->toContain('Catedral')
        ->and(json_encode($claim, JSON_UNESCAPED_UNICODE))->toContain('Rocío Valdivia Paz');
});

it('CRM-T24 JOB-04: las actividades pendientes vencidas pasan a vencida y su asesor recibe un aviso', function () {
    lockScheduledJobs();
    freezeBusinessToday();
    $activity = withinTenant(tenantA(), function (): object {
        $row = DB::table('crm_activities')->where('status', 'pendiente')->orderBy('code')->first(['id', 'owner_id']);
        DB::table('crm_activities')->where('id', $row->id)->update(['due_at' => now()->subDay()]);
        DB::table('notif_messages')->where('event_code', 'actividad.vencida')->where('recipient_user_id', $row->owner_id)->delete();

        return $row;
    });

    dispatch_sync((new RemindCrmActivities)->forTenant((string) tenantA()->getKey()));
    dispatch_sync((new RemindCrmActivities)->forTenant((string) tenantA()->getKey()));

    [$status, $notices] = withinTenant(tenantA(), fn () => [
        DB::table('crm_activities')->where('id', $activity->id)->value('status'),
        DB::table('notif_messages')->where('event_code', 'actividad.vencida')->where('recipient_user_id', $activity->owner_id)->count(),
    ]);

    expect($status)->toBe('vencida')->and($notices)->toBe(1);
});
