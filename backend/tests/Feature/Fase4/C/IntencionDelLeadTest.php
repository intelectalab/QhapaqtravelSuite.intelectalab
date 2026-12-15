<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function f4cNuevoLead(array $data): array
{
    $code = (string) test()->postJson('/api/v1/crm/leads', ['given_names' => 'Lucía', 'paternal_surname' => 'Mamani', ...$data], critical())->assertCreated()->json('data.code');

    return test()->getJson("/api/v1/crm/leads/{$code}")->assertOk()->json('data');
}

function f4cDiaDeViaje(int $days): string
{
    return Carbon::now('America/Lima')->addDays($days)->toDateString();
}

it('un lead que viaja en tres semanas con ocho pasajeros queda por encima de uno completo que viaja en un año', function () {
    actingAsSeed('U01');
    $soon = f4cNuevoLead(['phone' => '9'.random_int(10000000, 99999999), 'travel_date' => f4cDiaDeViaje(21), 'pax' => 8]);
    $complete = f4cNuevoLead(['email' => 'lucia.'.random_int(1000, 9999).'@correo.pe', 'phone' => '9'.random_int(10000000, 99999999), 'company' => 'Andes SAC', 'travel_date' => f4cDiaDeViaje(365), 'pax' => 2]);

    expect($soon['intent']['score'])->toBeGreaterThan($complete['intent']['score'])
        ->and($complete['quality'])->toBeGreaterThan($soon['quality'])
        ->and($soon['score'])->toBe($soon['quality']);

    $signals = collect($soon['intent']['signals'])->keyBy('key');
    expect($signals->keys()->all())->toBe(['travel', 'group', 'returning', 'ticket', 'source'])
        ->and($signals['travel'])->toMatchArray(['points' => 30, 'max' => 30, 'detail' => 'Viaja en 21 días'])
        ->and($signals['group'])->toMatchArray(['points' => 20, 'detail' => '8 pasajeros'])
        ->and(collect($this->getJson('/api/v1/crm/leads')->json('data'))->firstWhere('code', $soon['code'])['intent']['score'])->toBe($soon['intent']['score']);
});

it('suma si ya es cliente y si viene de una fuente que convierte', function () {
    actingAsSeed('U01');
    $client = withinTenant(tenantA(), fn () => DB::table('crm_clients')->whereNull('deleted_at')->whereNotNull('email_norm')->first(['code', 'email']));
    $lead = f4cNuevoLead(['email' => $client->email, 'source' => 'referido', 'duplicate_resolution' => 'create_new']);
    $signals = collect($lead['intent']['signals'])->keyBy('key');

    expect($signals['returning']['points'])->toBe(20)
        ->and($signals['returning']['detail'])->toContain($client->code)
        ->and($signals['source']['points'])->toBe(15);
});

it('los pesos se ajustan por agencia y quedan auditados', function () {
    actingAsSeed('U01');
    $lead = f4cNuevoLead(['phone' => '9'.random_int(10000000, 99999999), 'travel_date' => f4cDiaDeViaje(10), 'pax' => 8]);
    expect($lead['intent']['score'])->toBe(50);

    $this->putJson('/api/v1/crm/lead-settings', ['intent_weights' => ['travel' => 10, 'group' => 40]], critical())
        ->assertOk()->assertJsonPath('data.values.intent_weights', ['travel' => 10, 'group' => 40, 'returning' => 20, 'ticket' => 15, 'source' => 15]);
    $this->getJson("/api/v1/crm/leads/{$lead['code']}")->assertJsonPath('data.intent.score', 50)->assertJsonPath('data.intent.signals.0.points', 10);

    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración')->where('entity_id', 'crm_leads.intent_weights')->value('after_value')))->toContain('Cercanía del viaje 10');
    expect($this->putJson('/api/v1/crm/lead-settings', ['intent_weights' => ['clima' => 10]], critical()))->toBeApiError(422, 'CRM-BR-01');
    expect($this->putJson('/api/v1/crm/lead-settings', ['intent_weights' => ['travel' => 80]], critical()))->toBeApiError(422);
});

it('la calificación BANT sigue igual y no se mezcla con la intención', function () {
    actingAsSeed('U01');
    $lead = f4cNuevoLead(['phone' => '9'.random_int(10000000, 99999999), 'owner_id' => (string) seedUser('U03')->id, 'channel' => 'whatsapp', 'source' => 'referido', 'interest' => 'paquete']);
    $intent = $lead['intent']['score'];

    $this->postJson("/api/v1/crm/leads/{$lead['code']}/qualify", ['budget' => 25, 'authority' => 10, 'need' => 10, 'timeline' => 10, 'mark_qualified' => true, 'lock_version' => $lead['lock_version']], critical())
        ->assertOk()->assertJsonPath('data.score', 55)->assertJsonPath('data.status', 'calificado')->assertJsonPath('data.intent.score', $intent);
});
