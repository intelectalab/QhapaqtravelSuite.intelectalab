<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

function otaoLiqConnection(): array
{
    return withinTenant(tenantA(), function (): array {
        $admin = (string) DB::table('iam_users')->where('code', 'U01')->value('id');
        $id = (string) DB::table('channel_ota_connections')->insertGetId([
            'code' => 'OTA-LIQ-01',
            'ota' => 'viator',
            'name' => 'Viator liquidaciones',
            'account_ref' => 'SUP-LIQ',
            'webhook_secret_encrypted' => Crypt::encryptString('secreto-liq'),
            'public_token' => 'liqtoken0001',
            'commission_pct' => '20.00',
            'status' => 'conectado',
            'created_by' => $admin,
            'updated_by' => $admin,
        ]);
        $reservation = (string) DB::table('booking_reservations')->orderBy('code')->value('id');
        $rows = [];

        foreach (range(1, 200) as $n) {
            $rows[] = [
                'connection_id' => $id,
                'ota_booking_ref' => sprintf('BR-%04d', $n),
                'payload' => '{}',
                'travel_date' => sprintf('2027-01-%02d', ($n % 28) + 1),
                'pax' => 2,
                'gross_amount' => '100.00',
                'net_amount' => '80.00',
                'currency' => 'USD',
                'status' => $n === 30 ? 'cancelada' : 'confirmada',
                'reservation_id' => $n === 30 ? null : $reservation,
            ];
        }

        DB::table('channel_ota_bookings')->insert($rows);

        return ['id' => $id, 'code' => 'OTA-LIQ-01', 'reservation' => $reservation];
    });
}

function otaoLiqCsv(array $lines): string
{
    $csv = "Liquidación Viator — enero 2027\n\nBooking Reference;Travel Date;Currency;Gross;Commission;Net Amount\n";

    foreach ($lines as $line) {
        $csv .= implode(';', $line)."\n";
    }

    return $csv."Total;;;;;\n";
}

function otaoLiqLines(): array
{
    $lines = [];

    foreach (range(1, 198) as $n) {
        $net = match ($n) {
            5 => '80,30',
            10 => '70,00',
            20 => '75,00',
            default => '80,00',
        };
        $lines[] = [sprintf('BR-%04d', $n), sprintf('%02d/01/2027', ($n % 28) + 1), $n === 40 ? 'EUR' : 'USD', $n === 10 ? '87,50' : '100,00', $n === 20 ? '25,00' : ($n === 10 ? '17,50' : '20,00'), $net];
    }

    $lines[] = ['BR-0050', '23/01/2027', 'USD', '100,00', '20,00', '80,00'];
    $lines[] = ['BR-9999', '15/01/2027', 'USD', '100,00', '20,00', '80,00'];

    return $lines;
}

function otaoLiqImport(string $csv, array $extra = []): TestResponse
{
    return test()->post('/api/v1/finance/ota-settlements', ['connection' => 'OTA-LIQ-01', 'file' => UploadedFile::fake()->createWithContent('liquidacion.csv', $csv), ...$extra], ['Accept' => 'application/json']);
}

it('incidencia 14: una liquidación de 200 líneas se cruza sola y deja solo las diferencias reales con su motivo', function () {
    otaoLiqConnection();
    actingAsSeed('U01');

    $settlement = otaoLiqImport(otaoLiqCsv(otaoLiqLines()), ['payout_ref' => 'PAY-2027-01', 'declared_total' => '15905.30'])->assertCreated()->json('data');

    expect($settlement['lines_count'])->toBe(200)
        ->and($settlement['currency'])->toBe('USD')
        ->and($settlement['period_from'])->toBe('2027-01-01')
        ->and($settlement['period_to'])->toBe('2027-01-28')
        ->and($settlement['matched_count'])->toBe(194)
        ->and($settlement['open_count'])->toBe(8)
        ->and($settlement['status'])->toBe('abierta')
        ->and($settlement['open_by_reason'])->toEqual(['monto_distinto' => 1, 'comision_distinta' => 1, 'cancelada' => 1, 'moneda_distinta' => 1, 'duplicada' => 1, 'no_encontrada' => 1, 'no_liquidada' => 2]);

    $open = collect($this->getJson("/api/v1/finance/ota-settlements/{$settlement['code']}/lines?filter[status]=diferencia&page[size]=50")->assertOk()->json('data'))->keyBy('ota_booking_ref');
    expect($open['BR-0010']['reason'])->toBe('monto_distinto')
        ->and($open['BR-0010']['difference_amount'])->toBe('-10.00')
        ->and($open['BR-0010']['expected_net'])->toBe('80.00')
        ->and($open['BR-0010']['reason_label'])->not->toBeEmpty()
        ->and($open['BR-0020']['reason'])->toBe('comision_distinta')
        ->and($open['BR-9999']['reason'])->toBe('no_encontrada')
        ->and($open->has('BR-0005'))->toBeFalse()
        ->and($open['BR-0199']['kind'])->toBe('faltante')
        ->and($open['BR-0200']['reason'])->toBe('no_liquidada');

    $this->getJson('/api/v1/finance/ota-settlements/differences?filter[reason]=no_liquidada')->assertOk()->assertJsonCount(2, 'data');
    $overview = $this->getJson('/api/v1/finance/ota-settlements/overview')->assertOk()->json('data');
    expect($overview['kpis']['open'])->toBe(8)
        ->and(collect($overview['reasons'])->firstWhere('value', 'duplicada')['count'])->toBe(1);

    expect(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Liquidación OTA')->where('entity_id', $settlement['code'])->where('action', 'importar')->exists()))->toBeTrue();
    otaoLiqImport(otaoLiqCsv([['BR-0001', '02/01/2027', 'USD', '100,00', '20,00', '80,00']]), ['payout_ref' => 'PAY-2027-01'])->assertStatus(409);
});

it('incidencia 14: cada diferencia queda registrada hasta que alguien la cierra con un motivo', function () {
    otaoLiqConnection();
    actingAsSeed('U01');
    $settlement = otaoLiqImport(otaoLiqCsv(otaoLiqLines()))->assertCreated()->json('data');
    $line = collect($this->getJson("/api/v1/finance/ota-settlements/{$settlement['code']}/lines?filter[reason]=comision_distinta")->json('data'))->first();

    $this->postJson("/api/v1/finance/ota-settlement-lines/{$line['id']}/resolve", ['resolution' => 'aceptada'])->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->postJson("/api/v1/finance/ota-settlement-lines/{$line['id']}/resolve", ['resolution' => 'liquidada_despues', 'note' => 'No aplica aquí'])->assertUnprocessable()->assertJsonValidationErrors('resolution');

    $this->postJson("/api/v1/finance/ota-settlement-lines/{$line['id']}/resolve", ['resolution' => 'aceptada', 'note' => 'Viator aplicó 25 % por promoción de temporada.'])->assertOk()
        ->assertJsonPath('data.status', 'resuelta')
        ->assertJsonPath('data.resolution', 'aceptada')
        ->assertJsonPath('data.reason', 'comision_distinta')
        ->assertJsonPath('data.resolution_note', 'Viator aplicó 25 % por promoción de temporada.');
    $this->postJson("/api/v1/finance/ota-settlement-lines/{$line['id']}/resolve", ['resolution' => 'descartada', 'note' => 'Segundo intento'])->assertStatus(409);

    expect($this->getJson("/api/v1/finance/ota-settlements/{$settlement['code']}")->json('data.open_count'))->toBe(7)
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Liquidación OTA')->where('action', 'resolver_diferencia')->exists()))->toBeTrue();

    $this->postJson("/api/v1/finance/ota-settlements/{$settlement['code']}/rematch")->assertOk()->assertJsonPath('data.open_count', 7);
    expect(collect($this->getJson("/api/v1/finance/ota-settlements/{$settlement['code']}/lines?filter[status]=resuelta")->json('data'))->pluck('id')->all())->toBe([$line['id']]);
});

it('incidencia 14: recruzar encuentra la reserva que llegó después y una liquidación posterior cierra el faltante', function () {
    $connection = otaoLiqConnection();
    actingAsSeed('U01');
    $first = otaoLiqImport(otaoLiqCsv(otaoLiqLines()))->assertCreated()->json('data');

    withinTenant(tenantA(), fn () => DB::table('channel_ota_bookings')->insert(['connection_id' => $connection['id'], 'ota_booking_ref' => 'BR-9999', 'payload' => '{}', 'travel_date' => '2027-01-15', 'pax' => 2, 'gross_amount' => '100.00', 'net_amount' => '80.00', 'currency' => 'USD', 'status' => 'confirmada', 'reservation_id' => $connection['reservation']]));
    $this->postJson("/api/v1/finance/ota-settlements/{$first['code']}/rematch")->assertOk()->assertJsonPath('data.open_count', 7)->assertJsonPath('data.matched_count', 195);

    $second = otaoLiqImport(otaoLiqCsv([['BR-0200', '01/02/2027', 'USD', '100,00', '20,00', '80,00']]), ['period_from' => '2027-02-01', 'period_to' => '2027-02-28'])->assertCreated()->json('data');
    expect($second['matched_count'])->toBe(1)->and($second['status'])->toBe('conciliada');

    $closed = collect($this->getJson("/api/v1/finance/ota-settlements/{$first['code']}/lines?filter[status]=resuelta")->json('data'))->firstWhere('ota_booking_ref', 'BR-0200');
    expect($closed['resolution'])->toBe('liquidada_despues')->and($closed['settled_in'])->toBe($second['code'])
        ->and($this->getJson("/api/v1/finance/ota-settlements/{$first['code']}")->json('data.open_count'))->toBe(6);

    $this->deleteJson("/api/v1/finance/ota-settlements/{$second['code']}")->assertNoContent();
    expect($this->getJson("/api/v1/finance/ota-settlements/{$first['code']}")->json('data.open_count'))->toBe(7);
    $this->getJson("/api/v1/finance/ota-settlements/{$second['code']}")->assertNotFound();
});

it('incidencia 14: la tolerancia de la conexión decide qué diferencia de redondeo se acepta', function () {
    otaoLiqConnection();
    actingAsSeed('U01');
    withinTenant(tenantA(), fn () => DB::table('channel_ota_connections')->where('code', 'OTA-LIQ-01')->update(['settlement_tolerance' => '0.00']));

    $settlement = otaoLiqImport(otaoLiqCsv([['BR-0005', '06/01/2027', 'USD', '100,00', '19,70', '80,30'], ['BR-0006', '07/01/2027', 'USD', '100,00', '20,00', '80,00']]), ['period_from' => '2027-01-06', 'period_to' => '2027-01-07'])->assertCreated()->json('data');

    expect($settlement['matched_count'])->toBe(1)->and($settlement['open_by_reason']['comision_distinta'])->toBe(1)->and(array_keys($settlement['open_by_reason']))->not->toContain('monto_distinto');

    $this->patchJson("/api/v1/finance/ota-settlements/{$settlement['code']}", ['payout_ref' => 'PAY-77', 'declared_total' => '160.30'])->assertOk()->assertJsonPath('data.payout_ref', 'PAY-77')->assertJsonPath('data.total_gap', '0.00');
    otaoLiqImport("Columna A;Columna B\nX;1\n")->assertUnprocessable()->assertJsonPath('code', 'OTA-LIQ-01');
});

it('incidencia 14: un vendedor sin permiso de finanzas no ve ni importa liquidaciones', function () {
    otaoLiqConnection();
    actingAsSeed('U03');

    $this->getJson('/api/v1/finance/ota-settlements')->assertForbidden()->assertJsonPath('required_permissions', fn ($permissions) => in_array('finance.payments.register', (array) $permissions, true));
    otaoLiqImport(otaoLiqCsv(otaoLiqLines()))->assertForbidden();
});
