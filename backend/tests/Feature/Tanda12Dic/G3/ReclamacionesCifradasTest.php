<?php

use App\Domain\Crm\Support\ClaimText;
use App\Domain\Inbox\Support\MessageCipher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function g3ClaimRegister(): string
{
    return (string) test()->postJson('/api/v1/crm/claim-book', [
        'sede_id' => (string) withinTenant(tenantA(), fn () => DB::table('iam_sedes')->where('name', 'Lima — Miraflores')->value('id')),
        'type' => 'reclamo',
        'consumer_name' => 'Rosa Quispe Huamán',
        'consumer_doc_type' => 'DNI',
        'consumer_doc_number' => '45678912',
        'consumer_email' => 'rosa.quispe@correo.pe',
        'consumer_address' => 'Av. Grau 450, Cusco',
        'good_kind' => 'Servicio',
        'good_description' => 'Tour al Valle Sagrado',
        'detail' => 'El almuerzo incluido no se sirvió y no hubo explicación.',
        'request' => 'Devolución del almuerzo.',
        'email_consent' => true,
    ], critical())->assertCreated()->json('data.code');
}

function g3ClaimEvents(string $code): array
{
    $id = rowOf('crm_cases', $code)->id;

    return withinTenant(tenantA(), fn () => DB::table('crm_case_events')->where('case_id', $id)->orderBy('created_at')->pluck('message')->all());
}

it('el historial y el destinatario de la respuesta de una hoja quedan cifrados y la pantalla los lee en claro', function () {
    Queue::fake();
    actingAsSeed('U01');
    $code = g3ClaimRegister();

    $this->postJson("/api/v1/crm/claim-book/{$code}/response", ['decision' => 'Procedente', 'text' => 'Revisamos el servicio con el restaurante y confirmamos que el almuerzo no se sirvió.', 'actions' => 'Se devolverá el importe del almuerzo.'], critical())->assertOk();
    $this->postJson("/api/v1/crm/claim-book/{$code}/response/resend", [], critical())->assertOk();

    $events = g3ClaimEvents($code);
    $response = json_decode((string) rowOf('crm_cases', $code)->response, true);

    expect($events)->not->toBeEmpty()
        ->and(collect($events)->every(fn (string $message): bool => str_starts_with($message, MessageCipher::PREFIX)))->toBeTrue()
        ->and(implode(' ', $events))->not->toContain('rosa.quispe@correo.pe')
        ->and($response['sent_to'])->toStartWith(MessageCipher::PREFIX)
        ->and(collect($events)->map(fn (string $message) => ClaimText::text($message))->implode(' '))->toContain('rosa.quispe@correo.pe');

    $claim = collect($this->getJson('/api/v1/crm/claim-book')->assertOk()->json('data.claims'))->firstWhere('code', $code);

    expect($claim['response']['sent_to'])->toBe('rosa.quispe@correo.pe')
        ->and(collect($claim['log'])->pluck('message')->implode(' '))->toContain('Respuesta reenviada a rosa.quispe@correo.pe');

    $audit = withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Libro de reclamaciones')->where('action', 'reenviar_respuesta')->orderByDesc('occurred_at')->first(['after_value']));

    expect($audit->after_value)->toBe('r***@correo.pe');
});

it('el enmascarado deja la primera letra y el dominio y no cambia un texto ya enmascarado', function () {
    $masked = ClaimText::mask('Respuesta enviada a rosa.quispe@correo.pe y copia a j@agencia.com.pe');

    expect($masked)->toBe('Respuesta enviada a r***@correo.pe y copia a j***@agencia.com.pe')
        ->and(ClaimText::mask($masked))->toBe($masked);
});

it('reclamaciones:cifrar cifra el historial antiguo, enmascara la auditoría y es idempotente', function () {
    $db = DB::connection('pgsql_owner');
    $db->beginTransaction();

    try {
        $tenant = (string) tenantA()->getKey();
        $case = $db->table('crm_cases')->where('tenant_id', $tenant)->where('is_book', true)->orderBy('code')->first(['id', 'book_number']);
        $event = (string) Str::uuid7();
        $db->table('crm_case_events')->insert(['id' => $event, 'tenant_id' => $tenant, 'case_id' => $case->id, 'event' => 'seguimiento', 'message' => 'Respuesta enviada a mario.condori@correo.pe']);
        $audit = (string) Str::uuid7();
        $db->table('audit_events')->insert(['id' => $audit, 'tenant_id' => $tenant, 'code' => random_int(900000000, 999999999), 'actor_type' => 'user', 'entity' => 'Libro de reclamaciones', 'entity_id' => (string) $case->book_number, 'action' => 'reenviar_respuesta', 'after_value' => 'mario.condori@correo.pe', 'correlation_id' => (string) Str::uuid()]);

        $this->artisan('reclamaciones:cifrar')->assertSuccessful();

        $message = (string) $db->table('crm_case_events')->where('id', $event)->value('message');
        $trigger = $db->selectOne("select tgenabled from pg_trigger where tgname = 'trg_crm_case_events_append_only'");

        expect($message)->toStartWith(MessageCipher::PREFIX)
            ->and(ClaimText::text($message))->toBe('Respuesta enviada a mario.condori@correo.pe')
            ->and($db->table('audit_events')->where('id', $audit)->value('after_value'))->toBe('m***@correo.pe')
            ->and($trigger->tgenabled)->not->toBe('D');

        $this->artisan('reclamaciones:cifrar')->expectsTable(['Dato', 'Filas tratadas'], [['Historial de las hojas (cifrado)', 0], ['Correo de la respuesta (cifrado)', 0], ['Auditorías con correo (enmascarado)', 0]])->assertSuccessful();
    } finally {
        $db->rollBack();
    }
})->group('base-sola');
