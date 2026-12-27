<?php

declare(strict_types=1);

namespace App\Domain\Growth\Marketplace;

use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Support\PlatformInvoicer;
use App\Domain\Platform\Support\TenantNotice;
use App\Domain\Shared\Money\Decimal;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MarketplaceSettlements
{
    public const ENTITY = 'Liquidación marketplace';

    public const FEE_STATUSES = [
        'por_facturar' => 'Por facturar',
        'facturada' => 'Facturada',
        'sin_cargo' => 'Sin tarifa',
        'solo_registro' => 'Solo registro',
    ];

    public function __construct(
        private readonly PlatformInvoicer $invoicer,
        private readonly PlatformSession $session,
        private readonly TenantNotice $notice,
        private readonly TenantDatabase $tenantDb,
        private readonly TenantContext $context,
    ) {}

    public function run(CarbonImmutable $today): array
    {
        $policy = MarketplacePolicy::values();
        $cutoff = MarketplacePolicy::periodStart($today, $policy['period']);
        $count = ['settlements' => 0, 'orders' => 0, 'invoiced' => 0, 'invoiced_total' => '0.00', 'below_minimum' => 0, 'no_subscription' => 0, 'no_fx' => 0];

        $groups = $this->db()->table('platform_marketplace_orders')
            ->where('status', 'confirmada')->whereNull('settlement_id')->where('created_at', '<', $cutoff->utc())
            ->orderBy('created_at')
            ->get(['id', 'partnership_id', 'currency', 'created_at'])
            ->groupBy(fn (object $row): string => $row->partnership_id.'|'.$row->currency.'|'.MarketplacePolicy::periodStart(CarbonImmutable::parse((string) $row->created_at), $policy['period'])->toDateString());

        foreach ($groups as $rows) {
            $settled = $this->settle($rows, $policy);

            if ($settled !== null) {
                $count['settlements']++;
                $count['orders'] += $settled['orders_count'];
            }
        }

        if ($policy['fee_invoice'] === 'suscripcion') {
            $count = [...$count, ...$this->bill(Decimal::money($policy['min_fee']))];
        }

        return $count;
    }

    public function forAgency(string $me): array
    {
        $rows = $this->db()->table('platform_marketplace_settlements as st')
            ->join('tenants as s', 's.id', '=', 'st.seller_tenant_id')->join('tenants as r', 'r.id', '=', 'st.reseller_tenant_id')
            ->where(fn ($query) => $query->where('st.seller_tenant_id', $me)->orWhere('st.reseller_tenant_id', $me))
            ->orderByDesc('st.period_from')->orderBy('st.code')->limit(300)
            ->get(['st.*', 's.commercial_name as seller_name', 'r.commercial_name as reseller_name']);
        $orders = $this->db()->table('platform_marketplace_orders as o')->join('platform_marketplace_listings as l', 'l.id', '=', 'o.listing_id')
            ->whereIn('o.settlement_id', $rows->pluck('id')->all())->orderBy('o.created_at')
            ->get(['o.id', 'o.code', 'o.settlement_id', 'o.seller_tenant_id', 'o.seller_reservation_ref', 'o.reseller_reservation_ref', 'o.gross_amount', 'o.commission_amount', 'o.created_at', 'l.title'])
            ->groupBy('settlement_id');
        $refs = $orders->flatten(1)->map(fn (object $order): ?string => (string) $order->seller_tenant_id === $me ? $order->seller_reservation_ref : $order->reseller_reservation_ref)->filter()->values()->all();
        $codes = $refs === [] ? [] : DB::table('booking_reservations')->whereIn('id', $refs)->pluck('code', 'id')->all();
        $sold = $orders->flatten(1)->filter(fn (object $order): bool => (string) $order->seller_tenant_id === $me)->pluck('seller_reservation_ref')->filter()->values()->all();
        $balances = $this->balances($sold, array_values(array_diff($refs, $sold)));
        $policy = MarketplacePolicy::values();
        $next = MarketplacePolicy::periodEnd(MarketplacePolicy::periodStart(CarbonImmutable::now(MarketplacePolicy::TIMEZONE), $policy['period']), $policy['period'])->addDay();

        return [
            'settlements' => $rows->map(fn (object $row): array => $this->agencyRow($row, $me, $orders->get($row->id, collect()), $codes, $balances))->values()->all(),
            'policy' => ['period' => $policy['period'], 'period_label' => MarketplacePolicy::PERIODS[$policy['period']], 'fee_pct' => $policy['fee_pct'], 'next_run' => $next->toDateString()],
        ];
    }

    public function forConsole(): array
    {
        $rows = $this->db()->table('platform_marketplace_settlements as st')
            ->join('tenants as s', 's.id', '=', 'st.seller_tenant_id')->join('tenants as r', 'r.id', '=', 'st.reseller_tenant_id')
            ->leftJoin('platform_invoices as i', 'i.id', '=', 'st.fee_invoice_id')
            ->orderByDesc('st.period_from')->orderBy('st.code')->limit(500)
            ->get(['st.*', 's.commercial_name as seller_name', 's.code as seller_code', 'r.commercial_name as reseller_name', 'r.code as reseller_code', 'i.series as invoice_series', 'i.number as invoice_number']);
        $pending = $this->db()->table('platform_marketplace_orders')->where('status', 'confirmada')->whereNull('settlement_id')->selectRaw('count(*) as total, coalesce(sum(platform_fee_amount), 0) as fee')->first();
        $agencies = $this->db()->table('platform_marketplace_listings')->where('status', 'publicado')->distinct()->count('seller_tenant_id');

        return [
            'settlements' => $rows->map(fn (object $row): array => [
                ...$this->baseRow($row),
                'seller' => ['name' => $row->seller_name, 'code' => $row->seller_code],
                'reseller' => ['name' => $row->reseller_name, 'code' => $row->reseller_code],
                'platform_fee_amount' => Decimal::toApi($row->platform_fee_amount),
                'fee_status' => $row->fee_status,
                'fee_status_label' => self::FEE_STATUSES[$row->fee_status] ?? $row->fee_status,
                'invoice' => $row->invoice_number === null ? null : ['id' => (string) $row->fee_invoice_id, 'number' => "{$row->invoice_series}-{$row->invoice_number}"],
            ])->values()->all(),
            'pending' => ['orders' => (int) ($pending->total ?? 0), 'fee' => Decimal::toApi((string) ($pending->fee ?? '0'))],
            'agencies' => $agencies,
            'policy' => MarketplacePolicy::summary(),
        ];
    }

    private function settle(Collection $group, array $policy): ?array
    {
        $ids = $group->pluck('id')->all();

        $settled = $this->db()->transaction(function () use ($ids, $policy): ?array {
            $rows = $this->db()->table('platform_marketplace_orders')->whereIn('id', $ids)->where('status', 'confirmada')->whereNull('settlement_id')->lockForUpdate()->get();

            if ($rows->isEmpty()) {
                return null;
            }

            $first = $rows->first();
            $from = MarketplacePolicy::periodStart(CarbonImmutable::parse((string) $first->created_at), $policy['period']);
            $to = MarketplacePolicy::periodEnd($from, $policy['period']);
            $gross = $this->sum($rows, 'gross_amount');
            $commission = $this->sum($rows, 'commission_amount');
            $fee = $this->sum($rows, 'platform_fee_amount');
            $this->db()->select('select pg_advisory_xact_lock(hashtext(?))', ['platform:platform_marketplace_settlements:code']);
            $last = (int) $this->db()->table('platform_marketplace_settlements')->selectRaw("max(cast(substring(code from '([0-9]+)$') as bigint)) as n")->value('n');
            $code = 'LQM-'.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
            $id = (string) $this->db()->table('platform_marketplace_settlements')->insertGetId([
                'code' => $code,
                'partnership_id' => $first->partnership_id,
                'seller_tenant_id' => $first->seller_tenant_id,
                'reseller_tenant_id' => $first->reseller_tenant_id,
                'period_kind' => $policy['period'],
                'period_from' => $from->toDateString(),
                'period_to' => $to->toDateString(),
                'currency' => $first->currency,
                'orders_count' => $rows->count(),
                'gross_amount' => (string) $gross,
                'commission_amount' => (string) $commission,
                'net_amount' => (string) $gross->minus($commission),
                'platform_fee_amount' => (string) $fee,
                'fee_status' => match (true) {
                    $fee->isZero() => 'sin_cargo',
                    $policy['fee_invoice'] === 'solo_registro' => 'solo_registro',
                    default => 'por_facturar',
                },
            ]);
            $this->db()->table('platform_marketplace_orders')->whereIn('id', $rows->pluck('id')->all())->update(['status' => 'liquidada', 'settlement_id' => $id, 'updated_at' => now()]);
            $label = MarketplacePolicy::label($policy['period'], $from->toDateString(), $to->toDateString());
            $this->session->log(self::ENTITY, $code, 'liquidar', null, "{$label} · {$rows->count()} ventas · {$first->currency} {$gross->minus($commission)} al vendedor · tarifa {$first->currency} {$fee}");

            return ['code' => $code, 'label' => $label, 'orders_count' => $rows->count(), 'currency' => (string) $first->currency, 'net' => $gross->minus($commission), 'fee' => $fee, 'seller' => (string) $first->seller_tenant_id, 'reseller' => (string) $first->reseller_tenant_id];
        });

        if ($settled !== null) {
            $names = $this->db()->table('tenants')->whereIn('id', [$settled['seller'], $settled['reseller']])->pluck('commercial_name', 'id');
            $net = Decimal::display($settled['net'], $settled['currency']);
            $this->notice->send($settled['seller'], "Liquidación {$settled['code']} del mercado entre agencias", "Cerramos la liquidación {$settled['code']} de {$settled['label']} con {$names[$settled['reseller']]}: {$settled['orders_count']} ventas por {$net} que te debe la agencia aliada. Cada venta ya tiene su cuenta por cobrar en Finanzas. Puedes ver el detalle en Canales › Mercado entre agencias › Ventas y liquidaciones.");
            $this->notice->send($settled['reseller'], "Liquidación {$settled['code']} del mercado entre agencias", "Cerramos la liquidación {$settled['code']} de {$settled['label']} con {$names[$settled['seller']]}: {$settled['orders_count']} ventas por {$net} que le debes a la agencia que opera. Cada venta ya tiene su cuenta por pagar en Finanzas. Puedes ver el detalle en Canales › Mercado entre agencias › Ventas y liquidaciones.");
        }

        return $settled;
    }

    private function bill(BigDecimal $minimum): array
    {
        $count = ['invoiced' => 0, 'invoiced_total' => BigDecimal::zero()->toScale(2), 'below_minimum' => 0, 'no_subscription' => 0, 'no_fx' => 0];
        $sellers = $this->db()->table('platform_marketplace_settlements')->where('fee_status', 'por_facturar')->distinct()->pluck('seller_tenant_id');

        foreach ($sellers as $seller) {
            $subscription = $this->db()->table('subscriptions')->where('tenant_id', $seller)->where('status', '<>', 'canceled')->orderByDesc('created_at')->first();

            if ($subscription === null) {
                $count['no_subscription']++;

                continue;
            }

            $outcome = $this->db()->transaction(fn (): array => $this->billSeller((string) $seller, $subscription, $minimum));
            $count[$outcome['result']] = ($count[$outcome['result']] ?? 0) + 1;

            if ($outcome['result'] === 'invoiced') {
                $count['invoiced_total'] = $count['invoiced_total']->plus(Decimal::money($outcome['invoice']['total']));
                $this->notice->send((string) $seller, "Factura {$outcome['invoice']['number']} de la tarifa del mercado entre agencias", 'Facturamos la tarifa de plataforma del mercado entre agencias por las liquidaciones '.implode(', ', $outcome['codes']).'. Total: '.Decimal::display($outcome['invoice']['total'], 'PEN').' (incluye IGV). La factura está en Configuración › Suscripción y el detalle en Canales › Mercado entre agencias › Ventas y liquidaciones.');
            }
        }

        return [...$count, 'invoiced_total' => (string) $count['invoiced_total']];
    }

    private function billSeller(string $seller, object $subscription, BigDecimal $minimum): array
    {
        $rows = $this->db()->table('platform_marketplace_settlements as st')->join('tenants as r', 'r.id', '=', 'st.reseller_tenant_id')
            ->where('st.seller_tenant_id', $seller)->where('st.fee_status', 'por_facturar')
            ->orderBy('st.period_from')->orderBy('st.code')->lock('for no key update of st')
            ->get(['st.*', 'r.commercial_name as reseller_name']);

        if ($rows->isEmpty()) {
            return ['result' => 'empty'];
        }

        $rates = [];

        foreach ($rows->pluck('currency')->unique() as $currency) {
            $rate = $currency === MarketplacePolicy::FEE_CURRENCY ? '1' : $this->rate($seller, (string) $currency);

            if ($rate === null) {
                return ['result' => 'no_fx'];
            }

            $rates[$currency] = $rate;
        }

        $items = [];
        $total = BigDecimal::zero()->toScale(2);

        foreach ($rows as $row) {
            $amount = Decimal::convert(Decimal::money($row->platform_fee_amount), (string) $row->currency, MarketplacePolicy::FEE_CURRENCY, $rates[$row->currency])->toScale(2, RoundingMode::HALF_UP);
            $total = $total->plus($amount);
            $label = MarketplacePolicy::label((string) $row->period_kind, (string) $row->period_from, (string) $row->period_to);
            $original = $row->currency === MarketplacePolicy::FEE_CURRENCY ? '' : ' · '.Decimal::display($row->platform_fee_amount, (string) $row->currency).' al tipo de cambio '.$rates[$row->currency];
            $items[] = ["Mercado entre agencias · {$row->code} · {$label} · tarifa de plataforma de {$row->orders_count} ventas con {$row->reseller_name} (ventas ".Decimal::display($row->gross_amount, (string) $row->currency)."){$original}", 1, $amount, 'usage_overage'];
        }

        if ($total->isLessThan($minimum)) {
            return ['result' => 'below_minimum'];
        }

        $invoice = $this->invoicer->charge($subscription, 'manual', Carbon::parse((string) $rows->min('period_from'), MarketplacePolicy::TIMEZONE), Carbon::parse((string) $rows->max('period_to'), MarketplacePolicy::TIMEZONE), $items);
        $codes = $rows->pluck('code')->all();
        $this->db()->table('platform_marketplace_settlements')->whereIn('id', $rows->pluck('id')->all())->update(['fee_status' => 'facturada', 'fee_invoice_id' => $invoice['id'], 'updated_at' => now()]);
        $this->session->log(self::ENTITY, (string) $this->db()->table('tenants')->where('id', $seller)->value('code'), 'facturar', null, "{$invoice['number']} · ".implode(', ', $codes).' · '.Decimal::display($invoice['total'], 'PEN'));

        return ['result' => 'invoiced', 'invoice' => $invoice, 'codes' => $codes];
    }

    private function rate(string $tenantId, string $currency): ?string
    {
        $rate = $this->inTenant($tenantId, fn (): mixed => DB::table('fin_fx_rates')->where('currency_code', $currency)->orderByDesc('rate_date')->orderByDesc('effective_at')->value('rate_pen'));

        return $rate === null ? null : (string) BigDecimal::of((string) $rate)->toScale(6, RoundingMode::HALF_UP);
    }

    private function balances(array $sold, array $bought): array
    {
        if ($sold === [] && $bought === []) {
            return [];
        }

        $receivables = DB::table('fin_receivables')->whereIn('reservation_id', $sold)->where('kind', 'b2b')->whereNull('deleted_at')->where('status', '<>', 'cancelada')
            ->groupBy('reservation_id')->selectRaw('reservation_id, sum(amount) as amount, sum(paid_amount) as paid')->get();
        $payables = DB::table('fin_payables')->whereIn('reservation_id', $bought)->where('kind', 'servicio')->whereNull('deleted_at')->where('status', '<>', 'cancelada')
            ->groupBy('reservation_id')->selectRaw('reservation_id, sum(amount) as amount, sum(paid_amount) as paid')->get();

        return $receivables->concat($payables)->mapWithKeys(fn (object $row): array => [(string) $row->reservation_id => ['amount' => (string) $row->amount, 'paid' => (string) $row->paid]])->all();
    }

    private function agencyRow(object $row, string $me, Collection $orders, array $codes, array $balances): array
    {
        $seller = (string) $row->seller_tenant_id === $me;
        $amount = BigDecimal::zero()->toScale(2);
        $paid = BigDecimal::zero()->toScale(2);
        $tracked = 0;
        $lines = [];

        foreach ($orders as $order) {
            $ref = $seller ? $order->seller_reservation_ref : $order->reseller_reservation_ref;
            $balance = $ref !== null ? ($balances[(string) $ref] ?? null) : null;

            if ($balance !== null) {
                $tracked++;
                $amount = $amount->plus(Decimal::money($balance['amount']));
                $paid = $paid->plus(Decimal::money($balance['paid']));
            }

            $lines[] = [
                'code' => $order->code,
                'title' => $order->title,
                'reservation' => $ref !== null ? ($codes[(string) $ref] ?? null) : null,
                'gross_amount' => Decimal::toApi($order->gross_amount),
                'net_amount' => Decimal::toApi(Decimal::money($order->gross_amount)->minus(Decimal::money($order->commission_amount))),
                'created_at' => $order->created_at,
            ];
        }

        return [
            ...$this->baseRow($row),
            'role' => $seller ? 'vendedor' : 'revendedor',
            'partner' => $seller ? $row->reseller_name : $row->seller_name,
            'platform_fee_amount' => $seller ? Decimal::toApi($row->platform_fee_amount) : null,
            'fee_status' => $seller ? $row->fee_status : null,
            'fee_status_label' => $seller ? (self::FEE_STATUSES[$row->fee_status] ?? $row->fee_status) : null,
            'balance' => $tracked === 0 ? null : ['amount' => Decimal::toApi($amount), 'paid' => Decimal::toApi($paid), 'pending' => Decimal::toApi($amount->minus($paid)), 'kind' => $seller ? 'cobrar' : 'pagar'],
            'orders' => $lines,
        ];
    }

    private function baseRow(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'code' => $row->code,
            'period_kind' => $row->period_kind,
            'period_label' => MarketplacePolicy::label((string) $row->period_kind, (string) $row->period_from, (string) $row->period_to),
            'period_from' => (string) $row->period_from,
            'period_to' => (string) $row->period_to,
            'currency' => $row->currency,
            'orders_count' => (int) $row->orders_count,
            'gross_amount' => Decimal::toApi($row->gross_amount),
            'commission_amount' => Decimal::toApi($row->commission_amount),
            'net_amount' => Decimal::toApi($row->net_amount),
            'created_at' => $row->created_at,
        ];
    }

    private function sum(Collection $rows, string $field): BigDecimal
    {
        return $rows->reduce(fn (BigDecimal $sum, object $row): BigDecimal => $sum->plus(Decimal::money($row->{$field})), BigDecimal::zero()->toScale(2));
    }

    private function inTenant(string $tenantId, Closure $fn): mixed
    {
        $previous = $this->context->id();

        try {
            return $this->tenantDb->run($tenantId, $fn);
        } finally {
            $previous === null ? $this->context->clear() : $this->context->set($previous);
        }
    }

    private function db(): ConnectionInterface
    {
        return DB::connection(Marketplace::CONNECTION);
    }
}
