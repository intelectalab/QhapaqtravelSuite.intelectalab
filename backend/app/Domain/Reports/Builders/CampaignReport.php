<?php

declare(strict_types=1);

namespace App\Domain\Reports\Builders;

use App\Domain\Iam\Models\User;
use App\Domain\Marketing\Support\Attribution;
use App\Domain\Reports\Support\KpiReport;
use App\Domain\Reports\Support\ReportFilters;
use App\Domain\Reports\Support\ReportShape as S;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CampaignReport extends ReportBuilder
{
    private const NONE = 'sin_origen';

    public function build(User $viewer, ReportFilters $filters): array
    {
        $names = DB::table('mkt_campaigns')->get(['code', 'name'])->mapWithKeys(fn (object $row): array => [Str::lower((string) $row->code) => (string) $row->name])->all();
        $leads = $this->owned('crm_leads', 'l', $viewer, $filters)->where('l.status', '<>', 'duplicado')->get(['l.id', 'l.attribution', 'l.converted_opportunity_id']);
        $sold = $this->reservations($viewer, $filters)->get(['r.id', 'r.attribution', DB::raw("{$this->sales()} as sales")]);
        $opportunities = $leads->pluck('converted_opportunity_id')->filter()->unique()->values()->all();
        $won = $opportunities === [] ? [] : DB::table('quote_quotes as q')->join('booking_reservations as r', 'r.quote_id', '=', 'q.id')
            ->whereNull('q.deleted_at')->whereNull('r.deleted_at')->whereIn('r.status', KpiReport::SOLD)->whereIn('q.opportunity_id', $opportunities)
            ->distinct()->pluck('q.opportunity_id')->flip()->all();
        $leadRows = $leads->map(fn (object $row): array => ['last' => $this->key($row->attribution, 'last', $names), 'first' => $this->key($row->attribution, 'first', $names), 'won' => isset($won[(string) $row->converted_opportunity_id]), 'attributed' => $row->attribution !== null]);
        $saleRows = $sold->map(fn (object $row): array => ['last' => $this->key($row->attribution, 'last', $names), 'first' => $this->key($row->attribution, 'first', $names), 'sales' => (float) $row->sales]);
        $firstRevenue = $saleRows->groupBy(fn (array $row): string => $row['first']['key'])->map(fn (Collection $group): float => (float) $group->sum('sales'));
        $rows = $leadRows->pluck('last')->merge($saleRows->pluck('last'))->merge($saleRows->pluck('first'))->unique('key')->map(function (array $key) use ($leadRows, $saleRows, $firstRevenue): array {
            $mine = $leadRows->filter(fn (array $row): bool => $row['last']['key'] === $key['key']);
            $sales = $saleRows->filter(fn (array $row): bool => $row['last']['key'] === $key['key']);
            $revenue = round((float) $sales->sum('sales'), 2);

            return [
                'key' => $key['key'],
                'campaign' => $key['campaign'],
                'origin' => $key['origin'],
                'leads' => $mine->count(),
                'won' => $mine->where('won', true)->count(),
                'conversion' => S::rate($mine->where('won', true)->count(), $mine->count()),
                'reservations' => $sales->count(),
                'revenue' => $revenue,
                'ticket' => $sales->count() > 0 ? round($revenue / $sales->count(), 2) : null,
                'revenue_first' => round((float) ($firstRevenue[$key['key']] ?? 0), 2),
            ];
        })->sortBy([['revenue', 'desc'], ['revenue_first', 'desc'], ['leads', 'desc']])->values();
        $total = round((float) $saleRows->sum('sales'), 2);
        $withCampaign = round((float) $saleRows->filter(fn (array $row): bool => $row['last']['campaign'] !== null)->sum('sales'), 2);
        $attributed = $leadRows->where('attributed', true)->count();
        $wonCount = $leadRows->where('won', true)->count();
        $campaigns = $rows->filter(fn (array $row): bool => $row['campaign'] !== null && $row['leads'] > 0)->count();
        $top = $rows->filter(fn (array $row): bool => $row['revenue'] > 0 || $row['revenue_first'] > 0)->take(8);

        return [
            'kpis' => [
                S::kpi('attributed', 'Consultas con origen', $attributed, 'number', $leadRows->count() > 0 ? S::rate($attributed, $leadRows->count()).' % de '.$leadRows->count().' consultas' : null),
                S::kpi('campaigns', 'Campañas con consultas', $campaigns),
                S::kpi('conversion', 'Conversión a venta', S::rate($wonCount, $leadRows->count()), 'percent', "{$wonCount} consultas con reserva vendida"),
                S::kpi('ticket', 'Ticket promedio', $saleRows->count() > 0 ? $total / $saleRows->count() : null, 'money', $saleRows->count().' reservas vendidas'),
                S::kpi('revenue', 'Ingreso con campaña', $withCampaign, 'money', $total > 0 ? S::rate($withCampaign, $total).' % del ingreso del periodo' : null),
            ],
            'charts' => [
                S::chart('models', 'Ingreso por campaña según el contacto', 'pair', $top->map(fn (array $row): array => ['label' => $this->short($row), 'value' => $row['revenue'], 'value2' => $row['revenue_first']])->all(), 'money', ['labels' => array_values(Attribution::MODELS)]),
                S::chart('conversion', 'Conversión a venta por campaña', 'hbar', $rows->filter(fn (array $row): bool => $row['leads'] > 0)->take(8)->map(fn (array $row): array => S::point($this->short($row), (float) ($row['conversion'] ?? 0), ['count' => $row['leads']]))->all(), 'percent'),
            ],
            'table' => S::table([
                S::column('campaign', 'Campaña'),
                S::column('origin', 'Fuente / medio'),
                S::column('leads', 'Consultas', 'number'),
                S::column('won', 'Con venta', 'number'),
                S::column('conversion', 'Conversión', 'percent'),
                S::column('reservations', 'Reservas', 'number'),
                S::column('ticket', 'Ticket promedio', 'money'),
                S::column('revenue', 'Ingreso', 'money'),
                S::column('revenue_first', 'Ingreso primer contacto', 'money'),
            ], $rows->map(fn (array $row): array => [...$row, 'campaign' => $row['campaign'] ?? ($row['key'] === self::NONE ? 'Sin origen registrado' : 'Sin campaña')])->all(), [
                'campaign' => 'Total',
                'origin' => null,
                'leads' => $leadRows->count(),
                'won' => $wonCount,
                'conversion' => S::rate($wonCount, $leadRows->count()),
                'reservations' => $saleRows->count(),
                'ticket' => $saleRows->count() > 0 ? round($total / $saleRows->count(), 2) : null,
                'revenue' => $total,
                'revenue_first' => $total,
            ]),
        ];
    }

    private function key(mixed $value, string $model, array $names): array
    {
        $touch = Attribution::decode($value)[$model] ?? null;

        if ($touch === null) {
            return ['key' => self::NONE, 'campaign' => null, 'origin' => 'Sin dato'];
        }

        $origin = Attribution::label($touch);
        $campaign = $touch['campaign'] ?? null;

        return $campaign === null
            ? ['key' => 's:'.$origin, 'campaign' => null, 'origin' => $origin]
            : ['key' => 'c:'.Str::lower($campaign), 'campaign' => $names[Str::lower($campaign)] ?? $campaign, 'origin' => $origin];
    }

    private function short(array $row): string
    {
        return Str::limit($row['campaign'] ?? ($row['key'] === self::NONE ? 'Sin origen' : $row['origin']), 28);
    }
}
