<?php

use App\Domain\Finance\Support\CommissionDirectory;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

it('las cifras de cuentas por pagar del proveedor cuentan todas las filas aunque la tabla muestre 60', function () {
    actingAsSeed('U01');
    $provider = rowOf('catalog_providers', 'PRV-004', column: 'ref');
    $past = '2020-01-15';
    withinTenant(tenantA(), function () use ($provider, $past): void {
        $row = Arr::except((array) DB::table('fin_payables')->whereNull('deleted_at')->first(), ['id', 'created_at', 'updated_at']);
        foreach (range(1, 70) as $n) {
            $paid = $n % 2 === 0;
            DB::table('fin_payables')->insert([...$row, 'code' => "CXP-CNT-{$n}", 'provider_id' => $provider->id, 'amount' => 100, 'paid_amount' => $paid ? 100 : 0, 'status' => $paid ? 'pagada' : 'vencida', 'due_date' => $past, 'scheduled_date' => null, 'scheduled_bank_account_id' => null, 'scheduled_by' => null]);
        }
        DB::table('fin_payables')->insert([...$row, 'code' => 'CXP-CNT-X', 'provider_id' => $provider->id, 'amount' => 100, 'paid_amount' => 0, 'status' => 'cancelada', 'due_date' => $past, 'scheduled_date' => null, 'scheduled_bank_account_id' => null, 'scheduled_by' => null]);
    });
    $data = $this->getJson('/api/v1/catalog/providers/PRV-004')->assertOk()->json('data');
    $today = $data['today'];
    $expected = withinTenant(tenantA(), fn () => DB::table('fin_payables')->where('provider_id', $provider->id)->whereNull('deleted_at')
        ->selectRaw("count(*) as total, count(*) filter (where amount > paid_amount and status not in ('pagada', 'cancelada')) as open, count(*) filter (where due_date < ? and status not in ('pagada', 'cancelada')) as overdue, count(*) filter (where status = 'pagada') as paid", [$today])->first());

    expect($data['payables'])->toHaveCount(60)
        ->and($data['payable_counts']['total'])->toBe((int) $expected->total)->toBeGreaterThan(60)
        ->and($data['payable_counts']['open'])->toBe((int) $expected->open)->toBeGreaterThanOrEqual(35)
        ->and($data['payable_counts']['overdue'])->toBe((int) $expected->overdue)->toBeGreaterThanOrEqual(35)
        ->and($data['payable_counts']['paid'])->toBe((int) $expected->paid)->toBeGreaterThanOrEqual(35)
        ->and(collect($data['payables'])->where('code', 'CXP-CNT-X')->every(fn (array $row): bool => $row['overdue'] === false))->toBeTrue();
});

it('FIN-BR-27: la comisión del mes del portal B2B no cuenta las comisiones de reservas canceladas', function () {
    actingAsSeed('U13');
    $agency = rowOf('channel_b2b_agencies', 'AGB-01');
    withinTenant(tenantA(), function () use ($agency): void {
        $template = Arr::except((array) DB::table('fin_commissions')->where('beneficiary_agency_id', $agency->id)->whereNull('deleted_at')->first(), ['id', 'created_at', 'updated_at']);
        $reservations = DB::table('booking_reservations as r')->whereNull('r.deleted_at')
            ->whereNotExists(fn ($query) => $query->from('fin_commissions as c')->whereColumn('c.reservation_id', 'r.id')->where('c.kind', 'agencia_b2b')->whereNull('c.deleted_at'))
            ->orderBy('r.code')->limit(2)->get(['r.id', 'r.currency']);
        foreach ([['cancelada', 'COM-CNT-1'], ['confirmada', 'COM-CNT-2']] as $index => [$status, $code]) {
            $reservation = $reservations[$index];
            DB::table('booking_reservations')->where('id', $reservation->id)->update(['status' => $status]);
            DB::table('fin_commissions')->insert([...$template, 'code' => $code, 'reservation_id' => $reservation->id, 'settlement_request_id' => null, 'amount' => 500, 'currency' => $reservation->currency, 'fx_rate' => trim((string) $reservation->currency) === 'USD' ? 3.75 : null, 'status' => 'calculada', 'created_at' => now(), 'updated_at' => now()]);
        }
    });
    $monthStart = Carbon::today('America/Lima')->startOfMonth()->toDateString();
    $rows = withinTenant(tenantA(), fn () => DB::table('fin_commissions as c')->leftJoin('booking_reservations as r', 'r.id', '=', 'c.reservation_id')
        ->where('c.beneficiary_agency_id', $agency->id)->whereNull('c.deleted_at')->whereRaw('c.created_at::date >= ?', [$monthStart])->get(['c.amount', 'c.currency', 'r.status']));
    $sum = fn ($set): array => $set->groupBy('currency')->map(fn ($group): float => round($group->sum(fn (object $row): float => (float) $row->amount), 2))->sortKeys()->all();

    $month = collect($this->getJson('/api/v1/b2b/home')->assertOk()->json('data.commission_month'))->map(fn ($value): float => round((float) $value, 2))->sortKeys()->all();

    expect($month)->toBe($sum($rows->filter(fn (object $row): bool => in_array($row->status, CommissionDirectory::ELIGIBLE, true))))
        ->and($month)->not->toBe($sum($rows));
});

it('la vista previa del portal del cliente no cuenta propuestas vencidas como por responder', function () {
    actingAsSeed('U01');
    $today = Carbon::today('America/Lima')->toDateString();
    $client = withinTenant(tenantA(), function () use ($today): object {
        $quote = DB::table('quote_quotes as q')->join('crm_clients as c', 'c.id', '=', 'q.client_id')->whereNull('q.deleted_at')->whereNull('c.deleted_at')
            ->whereIn('q.status', ['enviada', 'vista', 'negociacion'])->orderBy('q.code')->first(['q.id', 'q.client_id', 'c.code']);
        DB::table('quote_quotes')->where('id', $quote->id)->update(['valid_until' => Carbon::parse($today)->subDays(3)->toDateString()]);

        return $quote;
    });
    $expected = withinTenant(tenantA(), fn () => DB::table('quote_quotes')->where('client_id', $client->client_id)->whereNull('deleted_at')->whereIn('status', ['enviada', 'vista', 'negociacion'])
        ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->count());

    $portal = $this->getJson('/api/v1/channels/customer-portal?client='.$client->code)->assertOk()->json('data.client');

    expect($portal['code'])->toBe($client->code)
        ->and($portal['kpis']['awaiting_quotes'])->toBe($expected)
        ->and(collect($portal['quotes'])->where('expired', false)->whereIn('status', ['enviada', 'vista', 'negociacion'])->count())->toBe($expected);
});
