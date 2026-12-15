<?php

use App\Domain\Admin\Support\HookSubscriptions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/apoyo.php';

beforeEach(function () {
    lockSeededBookings();
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    freezeBusinessToday();
    w3PauseSeeded();
});

it('Zapier prueba la conexión, se suscribe con la llave, recibe el lead nuevo y se da de baja', function () {
    $key = w3Key(['webhooks:manage', 'crm:write']);

    $connection = w3Call('GET', '/api/v1/integrations/connection', $key['token'])->assertOk()->json('data');
    expect($connection['credential'])->toMatchArray(['type' => 'api_key', 'code' => $key['code'], 'scopes' => ['webhooks:manage', 'crm:write']])
        ->and($connection['agency'])->not->toBe('')
        ->and(collect($connection['events'])->pluck('value'))->toContain('opportunity.lost');

    $subscription = w3Call('POST', '/api/v1/integrations/hook-subscriptions', $key['token'], ['target_url' => 'https://93.184.216.34/hooks/zapier', 'event' => 'lead.created', 'platform' => 'zapier'], critical())->assertCreated()->json('data');
    $row = rowOf('integration_webhooks', $subscription['id']);

    expect($subscription)->toMatchArray(['event' => 'lead.created', 'platform' => 'zapier', 'target_url' => 'https://93.184.216.34/hooks/zapier'])
        ->and($subscription['secret'])->toStartWith('whsec_')
        ->and($row->origin)->toBe('zapier')
        ->and($row->api_key_id)->toBe($key['id'])
        ->and($row->description)->toBe('Zapier · Contacto nuevo')
        ->and(w3Audited($subscription['id'], 'suscribir'))->toBeTrue();

    $lead = w3Call('POST', '/api/v1/crm/leads', $key['token'], w3Lead(['utm_source' => 'zapier', 'utm_medium' => 'formulario', 'utm_campaign' => 'zap-w3']))->assertCreated()->json('data.code');
    w3Relay();
    $deliveries = w3Deliveries($subscription['id']);

    expect($deliveries)->toHaveCount(1)
        ->and($deliveries[0]['entity'])->toBe($lead)
        ->and($deliveries[0]['payload']['data']['origin']['utm_campaign'])->toBe('zap-w3');

    w3Call('DELETE', "/api/v1/integrations/hook-subscriptions/{$subscription['id']}", $key['token'], [], critical())->assertOk()->assertJsonPath('data.deleted', true);
    w3Call('DELETE', "/api/v1/integrations/hook-subscriptions/{$subscription['id']}", $key['token'], [], critical())->assertOk();

    expect(rowOf('integration_webhooks', $subscription['id'])->status)->toBe('deleted');

    $panelHook = w3Hook(['lead.created']);
    expect(w3Call('DELETE', "/api/v1/integrations/hook-subscriptions/{$panelHook}", $key['token'], [], critical()))->toBeApiError(404);
});

it('revocar la llave apaga sus suscripciones, no deja reactivarlas y el conector deja de funcionar', function () {
    $keyId = (string) Str::uuid7();
    $keyCode = 'KEY-WREV';
    withinTenant(tenantA(), fn () => DB::table('integration_api_keys')->insert(['id' => $keyId, 'code' => $keyCode, 'name' => 'Make de la agencia', 'environment' => 'live', 'prefix' => 'qts_live_wrev', 'last4' => 'wrev', 'token_hash' => str_repeat('a', 64), 'scopes' => '{webhooks:manage}', 'status' => 'active']));
    $id = w3Hook(['lead.created'], ['origin' => 'make', 'api_key_id' => $keyId]);
    $other = w3Hook(['lead.created']);

    actingAsSeed('U01');
    $this->deleteJson("/api/v1/integrations/api-keys/{$keyCode}", ['reason' => 'Dejamos de usar Make'], critical())->assertSuccessful();
    $hook = rowOf('integration_webhooks', $id);

    expect($hook->status)->toBe('disabled')
        ->and($hook->disabled_reason)->toContain($keyCode)
        ->and(rowOf('integration_webhooks', $other)->status)->toBe('active')
        ->and(w3Audited($id, 'deshabilitar'))->toBeTrue()
        ->and($this->patchJson("/api/v1/integrations/webhooks/{$id}", ['status' => 'active'], critical()))->toBeApiError(422, 'API-BR-07');

    $revoked = w3Key(['webhooks:manage', 'crm:write'], ['status' => 'revoked']);

    expect(w3Call('POST', '/api/v1/crm/leads', $revoked['token'], w3Lead()))->toBeApiError(401, 'API_KEY_INVALID')
        ->and(w3Call('POST', '/api/v1/integrations/hook-subscriptions', $revoked['token'], ['target_url' => 'https://93.184.216.34/hooks/make', 'event' => 'lead.created'], critical()))->toBeApiError(401, 'API_KEY_INVALID')
        ->and(w3Call('GET', '/api/v1/integrations/connection', $revoked['token']))->toBeApiError(401, 'API_KEY_INVALID');
});

it('una suscripción de una llave vencida o de una aplicación OAuth sin acceso no recibe eventos', function () {
    $expired = w3Key(['webhooks:manage'], ['status' => 'expired']);
    $old = w3Key(['webhooks:manage'], ['expires_at' => now('America/Lima')->subDay()->toDateString()]);
    $fromExpired = w3Hook(['lead.created'], ['origin' => 'zapier', 'api_key_id' => $expired['id']]);
    $fromOld = w3Hook(['lead.created'], ['origin' => 'zapier', 'api_key_id' => $old['id']]);
    $fromOAuth = w3Hook(['lead.created'], ['origin' => 'make', 'oauth_client_id' => (string) Str::uuid7()]);
    $live = w3Hook(['lead.created'], ['origin' => 'api', 'api_key_id' => w3Key(['webhooks:manage'])['id']]);

    actingAsSeed('U02');
    $this->postJson('/api/v1/crm/leads', w3Lead())->assertCreated();
    w3Relay();

    expect(w3Deliveries($fromExpired))->toHaveCount(0)
        ->and(w3Deliveries($fromOld))->toHaveCount(0)
        ->and(w3Deliveries($fromOAuth))->toHaveCount(0)
        ->and(w3Deliveries($live))->toHaveCount(1)
        ->and(withinTenant(tenantA(), fn () => HookSubscriptions::live(DB::table('integration_webhooks')->whereIn('code', [$fromExpired, $fromOld, $fromOAuth, $live])->get())->pluck('code')->all()))->toBe([$live]);
});

it('la acción de crear lead pasa por la detección de duplicados: el repetido entra marcado o se suma al abierto', function () {
    $key = w3Key(['crm:write']);
    $body = w3Lead(['email' => 'formulario.repetido@prueba.pe', 'phone' => '+51 999 111 222']);

    $first = w3Call('POST', '/api/v1/crm/leads', $key['token'], [...$body, 'duplicate_resolution' => 'mark_duplicate'])->assertCreated()->json('data.code');
    $second = w3Call('POST', '/api/v1/crm/leads', $key['token'], [...$body, 'duplicate_resolution' => 'mark_duplicate'])->assertCreated()->json('data.code');
    $merged = w3Call('POST', '/api/v1/crm/leads', $key['token'], [...$body, 'duplicate_resolution' => 'merge', 'notes' => 'Llenó el formulario otra vez'])->assertCreated()->json('data');
    $repeated = rowOf('crm_leads', $second);

    expect(rowOf('crm_leads', $first)->status)->toBe('nuevo')
        ->and($repeated->status)->toBe('duplicado')
        ->and($repeated->duplicate_of_id)->toBe(rowOf('crm_leads', $first)->id)
        ->and($merged)->toMatchArray(['code' => $first, 'merged' => true])
        ->and(withinTenant(tenantA(), fn () => DB::table('crm_leads')->where('email_norm', 'formulario.repetido@prueba.pe')->whereIn('status', ['nuevo', 'contactado', 'calificado'])->count()))->toBe(1)
        ->and(rowOf('crm_leads', $first)->notes)->toContain('Llenó el formulario otra vez');
});

it('la llave registra una actividad, busca clientes por correo o documento y lee los catálogos para los desplegables', function () {
    $key = w3Key(['crm:read', 'crm:write']);
    $lead = w3Call('POST', '/api/v1/crm/leads', $key['token'], w3Lead())->assertCreated()->json('data.code');

    $activity = w3Call('POST', '/api/v1/crm/activities', $key['token'], ['kind' => 'registrada', 'type' => 'email', 'result' => 'Respondió el formulario de Zapier', 'related_type' => 'lead', 'related_code' => $lead], critical())->assertCreated()->json('data');
    $client = rowOf('crm_clients', 'CLI-0001');

    expect($activity['kind'])->toBe('registrada')
        ->and(rowOf('crm_activities', $activity['code'])->related_id)->toBe(rowOf('crm_leads', $lead)->id);

    $byEmail = w3Call('GET', '/api/v1/crm/client-lookup?email='.strtoupper((string) $client->email), $key['token'])->assertOk()->json('data');
    $byDocument = w3Call('GET', "/api/v1/crm/client-lookup?document={$client->doc_number}&doc_type=".strtolower((string) $client->doc_type), $key['token'])->assertOk()->json('data');

    expect(array_column($byEmail, 'code'))->toBe(['CLI-0001'])
        ->and($byDocument[0])->toMatchArray(['code' => 'CLI-0001', 'doc_number' => $client->doc_number])
        ->and(w3Call('GET', '/api/v1/crm/client-lookup?email=nadie@ningun-lado.pe', $key['token'])->assertOk()->json('data'))->toBe([])
        ->and(w3Call('GET', '/api/v1/crm/client-lookup', $key['token']))->toBeApiError(422)
        ->and(w3Call('GET', '/api/v1/crm/catalogs', $key['token'])->assertOk()->json('data'))->not->toBeEmpty();
});

it('las muestras tienen la forma del aviso y sin el alcance de webhooks la suscripción responde 403', function () {
    $key = w3Key(['webhooks:manage']);
    $samples = w3Call('GET', '/api/v1/integrations/hook-subscriptions/samples?event=opportunity.won', $key['token'])->assertOk()->json('data');

    expect($samples)->not->toBeEmpty()
        ->and($samples[0])->toHaveKeys(['id', 'type', 'api_version', 'created_at', 'data'])
        ->and($samples[0]['type'])->toBe('opportunity.won')
        ->and($samples[0]['data']['stage']['code'])->toBe('ganada')
        ->and(w3Call('GET', '/api/v1/integrations/hook-subscriptions/samples?event=no.existe', $key['token']))->toBeApiError(422);

    $reader = w3Key(['crm:read']);
    $forbidden = w3Call('POST', '/api/v1/integrations/hook-subscriptions', $reader['token'], ['target_url' => 'https://93.184.216.34/hooks/x', 'event' => 'lead.created'], critical());

    expect($forbidden)->toBeApiError(403, 'API_KEY_SCOPE')
        ->and($forbidden->json('error.required_permissions') ?? $forbidden->json('required_permissions'))->toBe(['webhooks:manage'])
        ->and(w3Call('POST', '/api/v1/integrations/hook-subscriptions', $key['token'], ['target_url' => 'http://inseguro.pe/hook', 'event' => 'lead.created'], critical()))->toBeApiError(422)
        ->and(w3Call('GET', '/api/v1/integrations/connection', $reader['token'])->assertOk()->json('data.credential.scopes'))->toBe(['crm:read']);

    actingAsSeed('U02');
    expect($this->postJson('/api/v1/integrations/hook-subscriptions', ['target_url' => 'https://93.184.216.34/hooks/x', 'event' => 'lead.created'], critical()))->toBeApiError(403);
});
