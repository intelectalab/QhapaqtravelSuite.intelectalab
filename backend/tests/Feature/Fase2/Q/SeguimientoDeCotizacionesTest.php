<?php

use App\Domain\Growth\Recovery\RecoveryDispatcher;
use App\Domain\Inbox\Support\MessageCipher;
use App\Domain\Integrations\Contracts\MessagingChannel;
use App\Domain\Integrations\Fake\FakeMessagingChannel;
use App\Domain\Integrations\Support\AgencyIntegrations;
use App\Domain\Quotes\Actions\QuoteFollowUps;
use App\Domain\Quotes\Support\FollowUpSettings;
use App\Jobs\RunQuoteFollowUps;
use App\Jobs\SendPlainMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

const FU_QUOTE = 'COT-2026-00185';

beforeEach(function () {
    Queue::fake();
    app()->instance(MessagingChannel::class, new FakeMessagingChannel);
});

function fuSend(string $code = FU_QUOTE, array $body = []): object
{
    actingAsSeed('U04');
    test()->postJson("/api/v1/quotes/{$code}/send", [...sendBody(), ...$body], critical((int) rowOf('quote_quotes', $code)->lock_version))->assertSuccessful();

    return rowOf('quote_quotes', $code);
}

function fuRow(string $code = FU_QUOTE): ?object
{
    return withinTenant(tenantA(), fn () => DB::table('quote_follow_ups as f')->join('quote_quotes as q', 'q.id', '=', 'f.quote_id')->where('q.code', $code)->first(['f.*']));
}

function fuSteps(string $code = FU_QUOTE): array
{
    return withinTenant(tenantA(), fn () => DB::table('quote_follow_up_steps as s')->join('quote_quotes as q', 'q.id', '=', 's.quote_id')->leftJoin('crm_activities as a', 'a.id', '=', 's.activity_id')
        ->where('q.code', $code)->orderBy('s.executed_at')->get(['s.*', 'a.subject as activity_subject', 'a.owner_id as activity_owner', 'a.type as activity_type', 'a.previous_activity_id'])->all());
}

function fuDue(string $code = FU_QUOTE): void
{
    withinTenant(tenantA(), fn () => DB::table('quote_follow_ups')->where('quote_id', rowOf('quote_quotes', $code)->id)->update(['next_at' => now()->subMinute()]));
}

function fuRun(): array
{
    return withinTenant(tenantA(), fn () => app(QuoteFollowUps::class)->run());
}

function fuSettings(array $values): void
{
    withinTenant(tenantA(), function () use ($values) {
        $current = (array) json_decode((string) DB::table('sys_settings')->where('section', FollowUpSettings::SECTION)->value('values'), true);
        $payload = ['values' => json_encode([...$current, ...$values], JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
        DB::table('sys_settings')->where('section', FollowUpSettings::SECTION)->exists()
            ? DB::table('sys_settings')->where('section', FollowUpSettings::SECTION)->update($payload)
            : DB::table('sys_settings')->insert(['tenant_id' => tenantA()->getKey(), 'section' => FollowUpSettings::SECTION, ...$payload]);
    });
}

function fuAudit(array $where): bool
{
    return (bool) withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function fuMails(string $needle): int
{
    return Queue::pushed(SendPlainMail::class, fn (SendPlainMail $mail): bool => str_contains($mail->body, $needle))->count();
}

it('enviar la cotización programa el seguimiento sin que el asesor haga nada', function () {
    $quote = fuSend();
    $row = fuRow();

    expect($row)->not->toBeNull()
        ->and($row->status)->toBe('activa')
        ->and((int) $row->steps_done)->toBe(0)
        ->and(abs(now()->addDays(2)->diffInMinutes($row->next_at)))->toBeLessThan(2)
        ->and(fuAudit(['entity' => 'Cotización', 'entity_id' => FU_QUOTE, 'action' => 'seguimiento_programado']))->toBeTrue();

    $view = $this->getJson('/api/v1/quotes/'.FU_QUOTE.'/follow-up')->assertOk()->json('data');
    expect($view['status'])->toBe('activa')
        ->and($view['situation']['kind'])->toBe('no_vista')
        ->and($view['plan'])->toHaveCount(2)
        ->and($view['purpose'])->toBe('Servicio')
        ->and($view['can'])->toBe(['pause' => true, 'resume' => false, 'stop' => true]);
    expect($quote->status)->toBe('enviada');
});

it('reenviar la cotización reinicia la cadencia desde el primer paso', function () {
    fuSend();
    fuDue();
    fuRun();
    expect((int) fuRow()->steps_done)->toBe(1);

    fuSend();
    expect((int) fuRow()->steps_done)->toBe(0)
        ->and(fuRow()->status)->toBe('activa')
        ->and(abs(now()->addDays(2)->diffInMinutes(fuRow()->next_at)))->toBeLessThan(2);
});

it('con el seguimiento apagado en la agencia, enviar no programa nada', function () {
    fuSettings(['enabled' => false]);
    fuSend();

    expect(fuRow())->toBeNull();
    $this->getJson('/api/v1/quotes/'.FU_QUOTE.'/follow-up')->assertOk()->assertJsonPath('data.status', 'apagada');
});

it('el paso crea la actividad del asesor y el mensaje cambia según si la vio o no', function () {
    fuSettings(['client_reminders' => true, 'unseen_channel' => 'email', 'seen_channel' => 'email']);
    $quote = fuSend();

    fuDue();
    fuRun();

    $steps = fuSteps();
    expect($steps)->toHaveCount(1)
        ->and($steps[0]->kind)->toBe('no_vista')
        ->and($steps[0]->purpose)->toBe('servicio')
        ->and($steps[0]->client_status)->toBe('enviado')
        ->and($steps[0]->client_channel)->toBe('email')
        ->and($steps[0]->activity_subject)->toContain('Confirma que le llegó')
        ->and((string) $steps[0]->activity_owner)->toBe((string) $quote->owner_id)
        ->and(fuMails('queremos asegurarnos de que te llegó'))->toBe(1)
        ->and(fuMails('vimos que revisaste'))->toBe(0);

    actingAsSeed('U04');
    $this->postJson('/api/v1/quotes/'.FU_QUOTE.'/views', ['note' => 'Lo confirmó por teléfono'], critical())->assertSuccessful();
    fuDue();
    fuRun();

    $steps = fuSteps();
    expect($steps)->toHaveCount(2)
        ->and($steps[1]->kind)->toBe('vista')
        ->and($steps[1]->activity_subject)->toContain('qué le falta para decidir')
        ->and((string) $steps[1]->previous_activity_id)->toBe((string) $steps[0]->activity_id)
        ->and(fuMails('vimos que revisaste'))->toBe(1)
        ->and(fuRow()->status)->toBe('completada')
        ->and(fuRow()->next_at)->toBeNull();
});

it('si no la vio, el recordatorio sale por otro canal que el del envío', function () {
    fuSettings(['client_reminders' => true]);
    fuSend();
    fuDue();
    fuRun();

    $step = fuSteps()[0];
    expect($step->kind)->toBe('no_vista')
        ->and($step->client_channel)->toBe('whatsapp')
        ->and($step->client_status)->toBe('enviado');
})->skip(fn () => ! withinTenant(tenantA(), fn () => app(AgencyIntegrations::class)->usable('whatsapp')), 'WhatsApp no está disponible en la agencia de prueba');

it('el recordatorio es de servicio: sale aunque el cliente se dio de baja del marketing', function () {
    fuSettings(['client_reminders' => true, 'unseen_channel' => 'email']);
    $quote = fuSend();
    withinTenant(tenantA(), function () use ($quote) {
        $revoked = DB::table('mkt_consents')->where('subject_type', 'client')->where('subject_id', $quote->client_id)->where('channel', 'email')->update(['status' => 'revocado', 'revoked_at' => now()->subDay(), 'revoke_source' => 'Enlace de baja']);
        $revoked > 0 || DB::table('mkt_consents')->insert(['code' => 'CNS-Q35', 'subject_type' => 'client', 'subject_id' => $quote->client_id, 'channel' => 'email', 'status' => 'revocado', 'granted_at' => now()->subYear(), 'source' => 'Prueba', 'evidence' => 'Baja de boletín', 'policy_version' => 'v1', 'revoked_at' => now()->subDay(), 'revoke_source' => 'Enlace de baja']);
    });

    fuDue();
    fuRun();

    expect(fuSteps()[0]->purpose)->toBe('servicio')
        ->and(fuSteps()[0]->client_status)->toBe('enviado')
        ->and(fuMails('queremos asegurarnos de que te llegó'))->toBe(1);
});

it('sin recordatorio al cliente, el paso solo crea la actividad', function () {
    fuSend();
    fuDue();
    fuRun();

    expect(fuSteps()[0]->client_status)->toBe('apagado')
        ->and(fuSteps()[0]->activity_subject)->not->toBeNull()
        ->and(Queue::pushed(SendPlainMail::class, fn (SendPlainMail $mail): bool => str_contains($mail->body, FU_QUOTE) && str_contains($mail->subject, 'propuesta'))->count())->toBe(0);
});

it('la secuencia se detiene cuando el cliente responde', function () {
    fuSettings(['client_reminders' => true, 'unseen_channel' => 'email']);
    $quote = fuSend();
    withinTenant(tenantA(), function () use ($quote) {
        $conversation = (string) Str::uuid7();
        $account = DB::table('collab_channel_accounts')->value('id');
        DB::table('collab_conversations')->insert(['id' => $conversation, 'code' => 'CNV-Q35', 'channel' => 'email', 'channel_account_id' => $account, 'external_thread_id' => 'q35', 'contact_name' => 'Cliente', 'subject' => MessageCipher::sealLabel('Consulta por la propuesta'), 'status' => 'abierta', 'priority' => 'media', 'client_id' => $quote->client_id, 'first_response_due_at' => now()->addHours(4), 'last_inbound_at' => now(), 'last_message_at' => now(), 'unread_count' => 1]);
        DB::table('collab_messages')->insert(['id' => (string) Str::uuid7(), 'conversation_id' => $conversation, 'channel' => 'email', 'direction' => 'in', 'body' => MessageCipher::seal('Gracias, lo reviso con mi familia'), 'sent_at' => now()->addMinute()]);
    });

    fuDue();
    fuRun();

    expect(fuRow()->status)->toBe('detenida')
        ->and(fuRow()->stop_reason)->toBe('respuesta')
        ->and(fuSteps())->toHaveCount(0)
        ->and(fuMails('queremos asegurarnos'))->toBe(0);
});

it('la secuencia se detiene cuando el asesor registra una actividad con el cliente', function () {
    fuSend();
    actingAsSeed('U04');
    $this->postJson('/api/v1/crm/activities', ['type' => 'llamada', 'subject' => 'Llamé para revisar la propuesta', 'due_at' => now()->addHour()->toIso8601String(), 'related_type' => 'quote', 'related_code' => FU_QUOTE], critical())->assertSuccessful();

    fuDue();
    fuRun();

    expect(fuRow()->status)->toBe('detenida')
        ->and(fuRow()->stop_reason)->toBe('actividad')
        ->and(fuRow()->stop_detail)->toContain('Llamé para revisar la propuesta')
        ->and(fuSteps())->toHaveCount(0);
});

it('completar la actividad que creó la cadencia no la corta', function () {
    fuSend();
    fuDue();
    fuRun();
    $activity = withinTenant(tenantA(), fn () => DB::table('crm_activities')->where('id', fuSteps()[0]->activity_id)->value('code'));

    actingAsSeed('U04');
    $this->postJson("/api/v1/crm/activities/{$activity}/complete", ['result' => 'No contestó'], critical())->assertSuccessful();
    fuRun();

    expect(fuRow()->status)->toBe('activa');
});

it('la secuencia se detiene cuando la cotización se aprueba o se rechaza', function (string $status, string $reason, array $extra) {
    fuSend();
    withinTenant(tenantA(), fn () => DB::table('quote_quotes')->where('code', FU_QUOTE)->update(['status' => $status, ...$extra]));

    fuRun();

    expect(fuRow()->status)->toBe('detenida')->and(fuRow()->stop_reason)->toBe($reason);
})->with([['aprobada', 'aprobada', ['approved_at' => '2026-09-29 15:00:00', 'approved_by_name' => 'Cliente de prueba', 'approval_channel' => 'Email']], ['rechazada', 'rechazada', ['rejected_at' => '2026-09-29 15:00:00', 'rejected_reason' => 'Le pareció caro']], ['negociacion', 'respuesta', []]]);

it('el asesor pausa, reanuda y corta la cadencia de su cotización', function () {
    fuSend();
    actingAsSeed('U04');
    $this->postJson('/api/v1/quotes/COT-2026-00185/follow-up/pause', ['note' => 'Está de viaje hasta el lunes'], critical())->assertOk()->assertJsonPath('data.status', 'pausada');
    fuDue();
    fuRun();
    expect(fuSteps())->toHaveCount(0);
    expect($this->postJson('/api/v1/quotes/COT-2026-00185/follow-up/pause', [], critical()))->toBeApiError(409, 'QTE-FU-01');

    actingAsSeed('U04');
    $this->postJson('/api/v1/quotes/COT-2026-00185/follow-up/resume', [], critical())->assertOk()->assertJsonPath('data.status', 'activa');
    fuRun();
    expect(fuSteps())->toHaveCount(1);

    actingAsSeed('U04');
    $this->postJson('/api/v1/quotes/COT-2026-00185/follow-up/stop', ['note' => 'Prefiere que lo llame yo'], critical())->assertOk()->assertJsonPath('data.status', 'detenida')->assertJsonPath('data.stop.reason', 'asesor');
    expect(fuAudit(['entity' => 'Cotización', 'entity_id' => FU_QUOTE, 'action' => 'seguimiento_detenido']))->toBeTrue()
        ->and(fuAudit(['entity' => 'Cotización', 'entity_id' => FU_QUOTE, 'action' => 'seguimiento_pausado']))->toBeTrue();
    expect($this->postJson('/api/v1/quotes/COT-2026-00185/follow-up/resume', [], critical()))->toBeApiError(409, 'QTE-FU-01');
});

it('pausar o cortar pide el permiso de enviar cotizaciones', function () {
    fuSend();
    actingAsSeed('U07');

    expect($this->postJson('/api/v1/quotes/'.FU_QUOTE.'/follow-up/stop', [], critical()))->toBeApiError(403);
    expect(fuRow()->status)->toBe('activa');
});

it('otra agencia no ve la cadencia de una cotización ajena', function () {
    fuSend();
    actingAsTenantBAdmin();

    expect($this->getJson('/api/v1/quotes/'.FU_QUOTE.'/follow-up'))->toBeApiError(404);
});

it('la agencia configura plazos y mensajes, con valores por defecto y auditoría', function () {
    actingAsSeed('U01');
    $url = '/api/v1/settings/quote-follow-up';

    $settings = $this->getJson($url)->assertOk()->json('data');
    expect($settings)->toMatchArray(['enabled' => true, 'first_days' => 2, 'repeat_days' => 3, 'max_steps' => 2, 'client_reminders' => false, 'unseen_channel' => 'otro', 'seen_channel' => 'mismo'])
        ->and($settings['unseen_message'])->toContain('{{enlace}}')
        ->and($settings['purpose'])->toBe('Servicio');

    $saved = $this->putJson('/api/v1/settings/quote-follow-up', ['first_days' => 3, 'max_steps' => 3, 'client_reminders' => true, 'lock_version' => $settings['lock_version']], critical())->assertOk()->json('data');
    expect($saved)->toMatchArray(['first_days' => 3, 'max_steps' => 3, 'client_reminders' => true]);
    expect(fuAudit(['entity' => 'Configuración', 'entity_id' => 'quote_follow_up.max_steps', 'action' => 'actualizar']))->toBeTrue();

    expect($this->putJson($url, ['first_days' => 3], critical()))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson($url, ['max_steps' => 9], critical())->assertStatus(422)->assertJsonValidationErrors('max_steps');
    $this->putJson($url, ['purpose' => 'comercial', 'repeat_days' => 4], critical())->assertOk()->assertJsonMissingPath('data.purpose_override');
    expect(withinTenant(tenantA(), fn () => app(FollowUpSettings::class)->read()))->not->toHaveKey('purpose');

    actingAsSeed('U04');
    expect($this->getJson($url))->toBeApiError(403);
});

it('los plazos configurados por la agencia se usan al programar', function () {
    fuSettings(['first_days' => 5, 'max_steps' => 1]);
    fuSend();

    expect(abs(now()->addDays(5)->diffInMinutes(fuRow()->next_at)))->toBeLessThan(2);

    fuDue();
    fuRun();
    expect(fuRow()->status)->toBe('completada');
});

it('JOB-COT-1 corre la cadencia como proceso programado de la agencia', function () {
    lockScheduledJobs();
    fuSend();
    fuDue();

    Queue::fake([SendPlainMail::class]);
    dispatch_sync((new RunQuoteFollowUps)->forTenant((string) tenantA()->getKey()));

    $run = withinTenant(tenantA(), fn () => DB::connection('pgsql_audit')->table('sys_job_runs')->where('tenant_id', tenantA()->getKey())->where('job_class', RunQuoteFollowUps::class)->orderByDesc('started_at')->first(['status', 'result']));
    expect(fuSteps())->toHaveCount(1);
    expect($run)->not->toBeNull()
        ->and($run->status)->toBe('ok')
        ->and($run->result)->toContain('1 paso de seguimiento');
});

it('la recuperación de ventas no vuelve a perseguir una cotización que ya tiene cadencia', function () {
    $quote = fuSend();

    $waiting = withinTenant(tenantA(), fn () => (new ReflectionMethod(RecoveryDispatcher::class, 'waitingQuotes'))->invoke(app(RecoveryDispatcher::class), now()->addYear()));

    expect($waiting->pluck('id')->all())->not->toContain((string) $quote->id);
});
