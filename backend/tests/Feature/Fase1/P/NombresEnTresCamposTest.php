<?php

use App\Domain\Booking\Rules\RuleResolver;
use App\Domain\Crm\Support\LeadDuplicates;
use App\Domain\Crm\Support\PersonName;
use App\Domain\Shared\Fiscal\Ruc;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function fase1pLead(array $extra = []): array
{
    return [
        'email' => 'personas.'.Str::lower(Str::random(10)).'@prueba.pe',
        'channel' => 'web',
        'source' => 'formulario_web',
        'interest' => 'paquete',
        'destination' => 'Cusco',
        ...$extra,
    ];
}

function fase1pLeadEdit(string $code, array $extra = []): array
{
    $lead = rowOf('crm_leads', $code);

    return ['email' => $lead->email, 'phone' => $lead->phone, 'channel' => $lead->channel_code, 'source' => $lead->source_code, 'interest' => $lead->interest_code, 'destination' => $lead->destination_label, 'pax' => (int) $lead->pax, ...$extra];
}

function fase1pFirstPassenger(string $code): object
{
    return withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', reservationRow($code)->id)->orderBy('seq')->first());
}

function fase1pSplit(string $full, ?string $origin = null): array
{
    $row = DB::selectOne('select * from app_person_name_split(?, app_person_name_hispanic(?))', [$full, $origin]);

    return [$row->given_names, $row->paternal_surname, $row->maternal_surname];
}

function fase1pCart(): string
{
    $slug = (string) withinTenant(tenantA(), fn () => DB::table('catalog_products')->where('code', 'CUS-PKG-5D4N')->value('slug'));
    foreach (['2026-11', '2026-12', '2027-01'] as $month) {
        foreach (test()->getJson("/api/v1/public/products/{$slug}/calendar?mes={$month}&viajeros=2", siteOf())->assertOk()->json('data.days') as $day) {
            if ($day['sellable']) {
                return (string) test()->postJson('/api/v1/public/carts/current/items', ['product' => $slug, 'date' => $day['date'], 'adults' => 2], siteOf(extra: critical()))->assertCreated()->json('data.token');
            }
        }
    }

    throw new RuntimeException('Sin fecha vendible');
}

function fase1pOrder(string $token, array $passengers): TestResponse
{
    return test()->withCredentials()->withUnencryptedCookie('ah_cart', $token)->postJson('/api/v1/public/checkout/orders', [
        'name' => 'Rosa Quispe Huamán', 'email' => 'rosa.personas@checkout.pe', 'phone' => '+51 955 111 222', 'country' => 'Perú', 'doc_type' => 'DNI', 'doc_number' => '44556677', 'billing_type' => 'Boleta',
        'passengers' => $passengers, 'pay_mode' => 'pagar_despues', 'terms' => true, 'privacy' => true,
    ], siteOf(extra: critical()));
}

it('el alta de lead pide nombres y apellidos por separado y arma el nombre completo para las lecturas de siempre', function () {
    actingAsSeed('U01');

    $this->postJson('/api/v1/crm/leads', fase1pLead(['given_names' => 'Rosa']))->assertStatus(422)->assertJsonValidationErrors(['paternal_surname']);
    $this->postJson('/api/v1/crm/leads', fase1pLead())->assertStatus(422)->assertJsonValidationErrors(['given_names']);

    $code = $this->postJson('/api/v1/crm/leads', fase1pLead(['given_names' => 'María de los Ángeles', 'paternal_surname' => 'De la Cruz', 'maternal_surname' => 'Quispe']))->assertCreated()->json('data.code');
    $row = rowOf('crm_leads', $code);

    expect([$row->given_names, $row->paternal_surname, $row->maternal_surname])->toBe(['María de los Ángeles', 'De la Cruz', 'Quispe'])
        ->and($row->full_name)->toBe('María de los Ángeles De la Cruz Quispe');

    $this->getJson("/api/v1/crm/leads/{$code}")->assertOk()
        ->assertJsonPath('data.name', 'María de los Ángeles De la Cruz Quispe')
        ->assertJsonPath('data.given_names', 'María de los Ángeles')
        ->assertJsonPath('data.paternal_surname', 'De la Cruz')
        ->assertJsonPath('data.maternal_surname', 'Quispe');

    $matches = withinTenant(tenantA(), fn () => app(LeadDuplicates::class)->find($row->email, null));
    expect(collect($matches)->firstWhere('code', $code)['name'])->toBe('María de los Ángeles De la Cruz Quispe');
});

it('un extranjero sin apellido materno se guarda con un solo apellido', function () {
    actingAsSeed('U01');
    $code = $this->postJson('/api/v1/crm/leads', fase1pLead(['given_names' => 'John Michael', 'paternal_surname' => 'Smith']))->assertCreated()->json('data.code');
    $row = rowOf('crm_leads', $code);

    expect($row->full_name)->toBe('John Michael Smith')->and($row->maternal_surname)->toBeNull();
});

it('el nombre en un solo campo sigue funcionando y se parte con prudencia', function () {
    actingAsSeed('U01');
    $code = $this->postJson('/api/v1/crm/leads', fase1pLead(['name' => 'Julio César Mena']))->assertCreated()->json('data.code');
    $row = rowOf('crm_leads', $code);

    expect($row->full_name)->toBe('Julio César Mena')
        ->and([$row->given_names, $row->paternal_surname, $row->maternal_surname])->toBe(['Julio César', 'Mena', null]);

    $this->patchJson("/api/v1/crm/leads/{$code}", fase1pLeadEdit($code, ['given_names' => 'Julio César', 'paternal_surname' => 'Mena', 'maternal_surname' => 'Ríos']), critical((int) rowOf('crm_leads', $code)->lock_version))->assertOk();
    expect(rowOf('crm_leads', $code)->full_name)->toBe('Julio César Mena Ríos');
});

it('la partición prudente respeta partículas, segundos nombres, extranjeros y marcadores', function () {
    withinTenant(tenantA(), function (): void {
        expect(fase1pSplit('Lucía Quispe Mamani'))->toBe(['Lucía', 'Quispe', 'Mamani'])
            ->and(fase1pSplit('Luis Alberto Huerta'))->toBe(['Luis Alberto', 'Huerta', null])
            ->and(fase1pSplit('Rosa Ugarte de Castañeda', 'Peruana'))->toBe(['Rosa', 'Ugarte', 'de Castañeda'])
            ->and(fase1pSplit('María José García del Solar'))->toBe(['María José', 'García', 'del Solar'])
            ->and(fase1pSplit('John Michael Smith', 'Estadounidense'))->toBe(['John Michael', 'Smith', null])
            ->and(fase1pSplit('Hannah van der Berg', 'Alemana'))->toBe(['Hannah', 'van der Berg', null])
            ->and(fase1pSplit('Cher'))->toBe(['Cher', null, null]);
    });

    $reservation = reservationRow('RES-2026-000347');
    $placeholder = withinTenant(tenantA(), function () use ($reservation): object {
        DB::table('booking_passengers')->insert(['reservation_id' => $reservation->id, 'seq' => 91, 'full_name' => 'Pasajero ADT 9 (por completar)', 'pax_type' => 'ADT', 'is_placeholder' => true]);

        return DB::table('booking_passengers')->where('reservation_id', $reservation->id)->where('seq', 91)->first(['given_names', 'paternal_surname', 'maternal_surname']);
    });
    expect(array_values((array) $placeholder))->toBe([null, null, null]);
});

it('el cliente persona guarda nombres y apellidos; la empresa conserva su razón social sin partir', function () {
    actingAsSeed('U01');
    $base = ['doc_type' => 'DNI', 'email' => 'cli.'.Str::lower(Str::random(8)).'@prueba.pe', 'country' => 'Perú', 'confirm_duplicate' => true];

    $code = $this->postJson('/api/v1/crm/clients', [...$base, 'kind' => 'persona', 'doc_number' => (string) random_int(40000000, 49999999), 'given_names' => 'Ana Lucía', 'paternal_surname' => 'Torres', 'maternal_surname' => 'Quispe'])->assertCreated()->json('data.code');
    $client = rowOf('crm_clients', $code);

    expect($client->name)->toBe('Ana Lucía Torres Quispe')
        ->and([$client->given_names, $client->paternal_surname, $client->maternal_surname])->toBe(['Ana Lucía', 'Torres', 'Quispe']);
    $this->getJson("/api/v1/crm/clients/{$code}")->assertOk()->assertJsonPath('data.name', 'Ana Lucía Torres Quispe')->assertJsonPath('data.paternal_surname', 'Torres');

    $company = $this->postJson('/api/v1/crm/clients', [...$base, 'kind' => 'empresa', 'doc_type' => 'RUC', 'doc_number' => Ruc::withCheckDigit('20'.random_int(10000000, 99999999)), 'email' => 'emp.'.Str::lower(Str::random(8)).'@prueba.pe', 'name' => 'Viajes del Sur S.A.C.'])->assertCreated()->json('data.code');
    $row = rowOf('crm_clients', $company);

    expect($row->name)->toBe('Viajes del Sur S.A.C.')->and($row->given_names)->toBeNull()->and($row->paternal_surname)->toBeNull();
    $this->postJson('/api/v1/crm/clients', [...$base, 'kind' => 'empresa', 'doc_type' => 'RUC', 'doc_number' => Ruc::withCheckDigit('20'.random_int(10000000, 99999999))])->assertStatus(422)->assertJsonValidationErrors(['name']);
});

it('el pasajero de la reserva guarda nombres y apellidos y las lecturas de nombre completo no cambian', function () {
    actingAsSeed('U01');
    $passenger = fase1pFirstPassenger('RES-2026-000347');

    $response = $this->patchJson("/api/v1/reservations/RES-2026-000347/passengers/{$passenger->id}", [
        'given_names' => 'Hannah', 'paternal_surname' => 'Becker', 'pax_type' => 'ADT', 'doc_type' => 'Pasaporte', 'doc_number' => 'C9X11223', 'nationality' => 'Alemana', 'birth_date' => '1991-06-14',
    ], critical(reservationLock('RES-2026-000347')))->assertOk();

    expect($response->json('data.full_name'))->toBe('Hannah Becker')
        ->and($response->json('data.given_names'))->toBe('Hannah')
        ->and($response->json('data.maternal_surname'))->toBeNull();

    $detail = collect($this->getJson('/api/v1/reservations/RES-2026-000347')->assertOk()->json('data.passengers'))->firstWhere('id', $passenger->id);
    expect($detail['full_name'])->toBe('Hannah Becker')->and($detail['paternal_surname'])->toBe('Becker');

    $this->patchJson("/api/v1/reservations/RES-2026-000347/passengers/{$passenger->id}", [
        'full_name' => 'Hannah Becker Schulz', 'pax_type' => 'ADT', 'doc_type' => 'Pasaporte', 'doc_number' => 'C9X11223', 'nationality' => 'Alemana', 'birth_date' => '1991-06-14',
    ], critical(reservationLock('RES-2026-000347')))->assertOk();
    $row = withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('id', $passenger->id)->first());

    expect([$row->given_names, $row->paternal_surname, $row->maternal_surname])->toBe(['Hannah Becker', 'Schulz', null]);
});

it('un pasajero que entra por el portal conserva la separación hasta la reserva', function () {
    actingAsSeed('U14');
    $code = (string) withinTenant(tenantA(), fn () => DB::table('booking_reservations')->where('client_id', DB::table('iam_users')->where('code', 'U14')->value('client_id'))->where('travel_from', '>', BUSINESS_TODAY)->whereNotIn('status', ['cancelada', 'borrador'])->orderBy('travel_from')->value('code'));
    $current = $this->getJson("/api/v1/portal/passenger/companions?trip={$code}")->assertOk()->json('data');
    $adults = collect($current['passengers'])->where('type', 'ADT')->values();
    $body = ['trip' => $code, 'passengers' => [
        ['seq' => $adults[0]['seq'], 'first_name' => 'Lucía Fernanda', 'paternal_surname' => 'Ramos', 'maternal_surname' => 'Paz', 'birth_date' => '1990-05-04', 'doc_type' => 'DNI', 'doc_number' => '70112233', 'nationality' => 'Perú'],
    ]];

    if (isset($adults[1])) {
        $body['passengers'][] = ['seq' => $adults[1]['seq'], 'first_name' => 'Pedro', 'last_name' => 'de la Torre Ugarte', 'birth_date' => '1988-02-11', 'doc_type' => 'DNI', 'doc_number' => '70112234', 'nationality' => 'Perú'];
    }

    $updated = $this->putJson('/api/v1/portal/passenger/companions', $body, ['If-Match' => (string) $current['lock_version']])->assertOk()->json('data');
    $reservation = idOf('booking_reservations', $code);
    $stored = fn (int $seq) => withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', $reservation)->where('seq', $seq)->first());

    expect([$stored($adults[0]['seq'])->given_names, $stored($adults[0]['seq'])->paternal_surname, $stored($adults[0]['seq'])->maternal_surname])->toBe(['Lucía Fernanda', 'Ramos', 'Paz'])
        ->and($stored($adults[0]['seq'])->full_name)->toBe('Lucía Fernanda Ramos Paz')
        ->and(collect($updated['passengers'])->firstWhere('seq', $adults[0]['seq'])['maternal_surname'])->toBe('Paz');

    if (isset($adults[1])) {
        expect([$stored($adults[1]['seq'])->given_names, $stored($adults[1]['seq'])->paternal_surname, $stored($adults[1]['seq'])->maternal_surname])->toBe(['Pedro', 'de la Torre', 'Ugarte']);
    }
});

it('la tienda en línea guarda nombres y apellidos del viajero sin concatenarlos', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    withinTenant(tenantA(), fn () => DB::table('sys_booking_rules')->where('code', 'R-PAY-LATER')->update(['enabled' => true, 'params' => json_encode(['holdHours' => 24])]));
    RuleResolver::invalidate((string) tenantA()->getKey());
    $travelers = webTravelers(2);
    $travelers[0] = [...$travelers[0], 'first_name' => 'Rosa María', 'last_name' => 'Quispe Huamán'];
    $travelers[1] = [...$travelers[1], 'first_name' => 'Thomas', 'last_name' => 'Keller'];

    $order = fase1pOrder(fase1pCart(), $travelers)->assertCreated()->json('data.code');
    $reservation = withinTenant(tenantA(), fn () => DB::table('booking_reservation_web_snapshots')->where('order_code', $order)->value('reservation_id'));
    $passengers = withinTenant(tenantA(), fn () => DB::table('booking_passengers')->where('reservation_id', $reservation)->orderBy('seq')->get());

    expect([$passengers[0]->given_names, $passengers[0]->paternal_surname, $passengers[0]->maternal_surname])->toBe(['Rosa María', 'Quispe', 'Huamán'])
        ->and($passengers[0]->full_name)->toBe('Rosa María Quispe Huamán')
        ->and([$passengers[1]->given_names, $passengers[1]->paternal_surname, $passengers[1]->maternal_surname])->toBe(['Thomas', 'Keller', null]);
});

it('el ayudante de nombres arma el nombre completo y separa los apellidos con partículas', function () {
    expect(PersonName::splitSurnames('de la Cruz Quispe'))->toBe(['de la Cruz', 'Quispe'])
        ->and(PersonName::splitSurnames('Keller'))->toBe(['Keller', null])
        ->and(PersonName::splitSurnames(''))->toBe([null, null])
        ->and(PersonName::values(['given_names' => ' Ana  ', 'paternal_surname' => 'Ríos', 'maternal_surname' => '']))->toBe(['full_name' => 'Ana Ríos', 'given_names' => 'Ana', 'paternal_surname' => 'Ríos', 'maternal_surname' => null])
        ->and(PersonName::values(['name' => 'Ana Ríos']))->toBe(['full_name' => 'Ana Ríos']);
});
