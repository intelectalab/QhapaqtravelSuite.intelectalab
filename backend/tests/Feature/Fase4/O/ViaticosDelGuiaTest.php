<?php

use App\Domain\Operations\Support\CashAdvanceDirectory;
use App\Domain\Operations\Support\EvidenceStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake((string) config('filesystems.default'));
    withinTenant(tenantA(), fn () => lockTreasury());
});

function f4oGuideOrder(): object
{
    return withinTenant(tenantA(), function (): object {
        $guide = (string) DB::table('iam_users')->where('code', 'U09')->value('guide_id');
        $assignment = DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->whereNotIn('o.status', ['completada', 'cancelada'])->whereNull('o.deleted_at')
            ->orderBy('o.code')->orderBy('a.service_date')->first(['a.id', 'a.order_id', 'a.reservation_service_id', 'o.code as order_code', 'o.reservation_id']);
        DB::table('ops_assignments')->where('guide_id', $guide)->where('id', '<>', $assignment->id)->update(['guide_id' => null, 'status' => 'pendiente', 'driver_id' => null, 'vehicle_id' => null]);
        DB::table('ops_assignments')->where('id', $assignment->id)->update(['status' => 'en_curso', 'guide_id' => $guide, 'service_date' => BUSINESS_TODAY, 'service_time' => '08:00', 'started_at' => now(), 'finished_at' => null]);
        DB::table('ops_cash_advances')->where('guide_id', $guide)->update(['status' => 'rendido', 'settled_at' => now()]);

        return (object) [...(array) $assignment, 'guide_id' => $guide];
    });
}

function f4oBalance(string $account): float
{
    return withinTenant(tenantA(), function () use ($account): float {
        $row = DB::table('fin_treasury_accounts')->where('code', $account)->first(['id', 'opening_balance']);
        $net = DB::table('fin_treasury_movements')->where('account_id', $row->id)->where('status', 'posted')->selectRaw("coalesce(sum(case when direction = 'in' then amount else -amount end), 0) as net")->value('net');

        return round((float) $row->opening_balance + (float) $net, 2);
    });
}

function f4oDeliver(object $fixture, array $extra = []): array
{
    return test()->postJson('/api/v1/ops/cash-advances', [
        'guide_id' => $fixture->guide_id, 'order' => $fixture->order_code, 'account' => 'CTA-01', 'currency' => 'PEN',
        'amount' => 300, 'expected_amount' => 320, 'purpose' => 'Entradas y almuerzo del grupo', ...$extra,
    ])->assertCreated()->json('data');
}

it('incidencia 21: Finanzas entrega un viático al guía y sale de la cuenta como movimiento de tesorería', function () {
    $fixture = f4oGuideOrder();
    $before = f4oBalance('CTA-01');
    actingAsSeed('U07');

    $advance = f4oDeliver($fixture);

    expect($advance['code'])->toStartWith('VIA-')
        ->and($advance['status'])->toBe('entregado')
        ->and($advance['target']['code'])->toBe($fixture->order_code)
        ->and($advance['movements'])->toHaveCount(1)
        ->and($advance['movements'][0]['type'])->toBe('guide_advance')
        ->and(f4oBalance('CTA-01'))->toBe(round($before - 300, 2))
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Viático', 'action' => 'entregar'])->exists()))->toBeTrue();

    $list = $this->getJson('/api/v1/ops/cash-advances?status=abiertos')->assertOk()->json('data');
    expect(collect($list['items'])->pluck('code'))->toContain($advance['code'])
        ->and(collect($list['pending_by_guide'])->firstWhere('guide_id', $fixture->guide_id)['pending'])->toEqual(300);
});

it('incidencia 21: Tesorería muestra lo que cada guía tiene por rendir y deja de mostrarlo al cerrar', function () {
    $fixture = f4oGuideOrder();
    actingAsSeed('U07');
    $advance = f4oDeliver($fixture);
    $mine = fn (): ?array => collect($this->getJson('/api/v1/treasury/accounts')->assertOk()->json('data.guide_advances'))->firstWhere('guide_id', $fixture->guide_id);

    expect($mine())->toMatchArray(['delivered' => 300, 'spent' => 0, 'pending' => 300, 'pending_pen' => 300, 'advances' => 1]);

    withinTenant(tenantA(), fn () => DB::table('ops_cash_advances')->where('id', $advance['id'])->update(['status' => 'rendido', 'settled_at' => now()]));
    expect($mine())->toBeNull();
});

it('incidencia 21: el anticipo que supera el tope del costo previsto pide confirmar el aviso', function () {
    $fixture = f4oGuideOrder();
    actingAsSeed('U07');

    expect($this->postJson('/api/v1/ops/cash-advances', [
        'guide_id' => $fixture->guide_id, 'order' => $fixture->order_code, 'account' => 'CTA-01', 'currency' => 'PEN', 'amount' => 500, 'expected_amount' => 200, 'purpose' => 'Entradas del grupo',
    ]))->toBeApiError(422, 'OPS-BR-100');

    expect($this->postJson('/api/v1/ops/cash-advances', [
        'guide_id' => $fixture->guide_id, 'order' => $fixture->order_code, 'account' => 'CTA-02', 'currency' => 'PEN', 'amount' => 100, 'purpose' => 'Entradas del grupo',
    ]))->toBeApiError(422, 'OPS-BR-102');

    $advance = f4oDeliver($fixture, ['amount' => 500, 'expected_amount' => 200, 'acknowledge' => true]);
    expect($advance['warnings_ack']['warnings'][0])->toContain('supera el 100 %');
});

it('incidencia 21: Operaciones rinde gastos con comprobante, los edita y los retira mientras el viático está abierto', function () {
    $fixture = f4oGuideOrder();
    actingAsSeed('U07');
    $advance = f4oDeliver($fixture);
    actingAsSeed('U05');

    $this->patchJson("/api/v1/ops/cash-advances/{$advance['id']}", ['purpose' => 'Entradas a Sacsayhuamán y almuerzo'])->assertOk()->assertJsonPath('data.purpose', 'Entradas a Sacsayhuamán y almuerzo');

    $detail = $this->post("/api/v1/ops/cash-advances/{$advance['id']}/expenses", [
        'category' => 'Entradas y boletos', 'amount' => '120.50', 'spent_on' => BUSINESS_TODAY, 'receipt_type' => 'ticket', 'series_number' => 'T001-55',
        'file' => UploadedFile::fake()->createWithContent('ticket.jpg', 'foto-del-ticket'),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data');

    expect($detail['status'])->toBe('rendido_parcial')
        ->and($detail['spent'])->toEqual(120.5)
        ->and($detail['expenses'][0]['evidence'])->not->toBeNull();

    $this->postJson("/api/v1/ops/cash-advances/{$advance['id']}/expenses", ['category' => 'Inventada', 'amount' => 10, 'spent_on' => BUSINESS_TODAY])->assertStatus(422);
    $this->deleteJson("/api/v1/ops/cash-advance-expenses/{$detail['expenses'][0]['id']}", ['reason' => 'Se cargó en el viático equivocado'])->assertOk();

    expect($this->getJson("/api/v1/ops/cash-advances/{$advance['id']}")->assertOk()->json('data.status'))->toBe('entregado');
});

it('incidencia 21: el guía rinde un gasto desde la app, también sin conexión, sin duplicarlo', function () {
    $fixture = f4oGuideOrder();
    actingAsSeed('U07');
    $advance = f4oDeliver($fixture);
    config(['access.experience_routes.mobile' => ['mobile.operator.', 'mobile.devices.']]);
    actingAsSeed('U09');
    $device = $this->postJson('/api/v1/mobile/devices', ['platform' => 'android', 'app_version' => '1.0.0'])->assertCreated()->json('data.id');

    $detail = $this->getJson("/api/v1/mobile/operator/assignments/{$fixture->id}")->assertOk()->json('data');
    expect(collect($detail['cash_advances'])->pluck('code'))->toContain($advance['code']);

    $upload = withinTenant(tenantA(), function (): array {
        $id = (string) Str::uuid7();
        $content = 'boleta-'.$id;
        $path = EvidenceStore::path((string) tenantA()->getKey(), $id, 'image/jpeg');
        EvidenceStore::disk()->put($path, $content);
        Cache::put(EvidenceStore::uploadKey((string) tenantA()->getKey(), $id), ['user_id' => seedUser('U09')->getKey(), 'path' => $path, 'file_name' => 'boleta.jpg', 'mime' => 'image/jpeg', 'size' => strlen($content), 'sha256' => hash('sha256', $content)], now()->addMinutes(30));

        return ['upload_id' => $id, 'sha256' => hash('sha256', $content)];
    });
    $action = ['client_action_id' => (string) Str::uuid7(), 'device_id' => $device, 'assignment_id' => $fixture->id, 'type' => 'advance_expense', 'occurred_at' => now()->toIso8601String(), 'offline' => true,
        'payload' => ['advance_id' => $advance['id'], 'category' => 'Alimentación del grupo', 'amount' => '80', 'latitude' => -13.5167, 'longitude' => -71.9781, ...$upload]];

    expect($this->postJson('/api/v1/mobile/operator/actions', $action)->assertOk()->json('data.result'))->toBe('applied')
        ->and($this->postJson('/api/v1/mobile/operator/actions', $action)->json('data.result'))->toBe('duplicate');

    $expense = withinTenant(tenantA(), fn () => DB::table('ops_cash_advance_expenses')->where('advance_id', $advance['id'])->first());
    expect($expense->source)->toBe('app')->and($expense->captured_offline)->toBeTrue()->and($expense->evidence_id)->not->toBeNull()->and((float) $expense->latitude)->toBe(-13.5167);

    $foreign = [...$action, 'client_action_id' => (string) Str::uuid7(), 'payload' => [...$action['payload'], 'advance_id' => (string) Str::uuid7()]];
    expect($this->postJson('/api/v1/mobile/operator/actions', $foreign)->json('data.result'))->toBe('rejected');
});

it('incidencia 21: al cerrar la rendición el saldo vuelve a caja y el gasto entra al costo de la reserva', function () {
    $fixture = f4oGuideOrder();
    actingAsSeed('U07');
    $advance = f4oDeliver($fixture);
    $this->postJson("/api/v1/ops/cash-advances/{$advance['id']}/expenses", ['category' => 'Entradas y boletos', 'amount' => 210, 'spent_on' => BUSINESS_TODAY])->assertCreated();
    $before = f4oBalance('CTA-07');

    $settled = $this->postJson("/api/v1/ops/cash-advances/{$advance['id']}/settle", ['account' => 'CTA-07', 'note' => 'Devolvió S/ 90 en efectivo'])->assertOk()->json('data');

    expect($settled['status'])->toBe('saldo_devuelto')
        ->and($settled['returned'])->toEqual(90)
        ->and(collect($settled['movements'])->pluck('type')->all())->toBe(['guide_advance', 'guide_advance_return'])
        ->and(f4oBalance('CTA-07'))->toBe(round($before + 90, 2));

    expect($this->postJson("/api/v1/ops/cash-advances/{$advance['id']}/expenses", ['category' => 'Propinas', 'amount' => 5, 'spent_on' => BUSINESS_TODAY]))->toBeApiError(409, 'OPS-BR-101');

    $cost = withinTenant(tenantA(), fn () => app(CashAdvanceDirectory::class)->costByReservation([(string) $fixture->reservation_id]));
    expect($cost->get((string) $fixture->reservation_id))->toEqual(210.0);
});

it('incidencia 21: el viático sin gastos se anula y su movimiento queda anulado en tesorería', function () {
    $fixture = f4oGuideOrder();
    actingAsSeed('U07');
    $advance = f4oDeliver($fixture);
    $before = f4oBalance('CTA-01');

    $voided = $this->postJson("/api/v1/ops/cash-advances/{$advance['id']}/void", ['reason' => 'El guía no salió'])->assertOk()->json('data');

    expect($voided['status'])->toBe('anulado')
        ->and($voided['movements'][0]['voided'])->toBeTrue()
        ->and(f4oBalance('CTA-01'))->toBe(round($before + 300, 2));
});

it('incidencia 21: Operaciones registra gastos pero no mueve dinero de tesorería', function () {
    $fixture = f4oGuideOrder();
    actingAsSeed('U05');

    expect($this->postJson('/api/v1/ops/cash-advances', ['guide_id' => $fixture->guide_id, 'order' => $fixture->order_code, 'account' => 'CTA-01', 'currency' => 'PEN', 'amount' => 10, 'purpose' => 'Prueba']))->toBeApiError(403);
    $this->getJson('/api/v1/ops/cash-advances/options')->assertOk()->assertJsonStructure(['data' => ['categories', 'guides', 'accounts', 'orders', 'departures', 'cap_pct']]);
});
