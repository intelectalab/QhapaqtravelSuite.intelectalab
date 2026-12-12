<?php

declare(strict_types=1);

namespace App\Domain\Growth\Recovery;

use App\Domain\Marketing\Support\CampaignTotals;
use App\Domain\Marketing\Support\MarketingMeasurement;
use App\Domain\Shared\Money\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RecoveryMetrics
{
    private const PEN = 'round(coalesce(r.total_amount, 0) * coalesce(r.fx_rate, 1), 2)';

    public function __construct(private readonly MarketingMeasurement $measurement) {}

    public function funnels(): array
    {
        return ['cart' => $this->carts(), 'quote' => $this->quotes(), 'abandoned_minutes' => $this->measurement->cartAbandonedMinutes()];
    }

    public function steps(): array
    {
        return DB::table('mkt_recovery_attempts as a')->leftJoin('booking_reservations as r', 'r.id', '=', 'a.recovered_reservation_id')
            ->groupBy('a.flow_id', 'a.attempt_no')->orderBy('a.attempt_no')
            ->selectRaw("a.flow_id, a.attempt_no, count(*) filter (where a.status in ('enviado','recuperado')) as sent, count(a.opened_at) as opened, count(a.clicked_at) as clicked, count(*) filter (where a.status = 'recuperado') as recovered, coalesce(sum(".self::PEN.") filter (where a.status = 'recuperado'), 0) as revenue")
            ->get()->groupBy('flow_id')
            ->map(fn ($rows): array => $rows->map(fn (object $row): array => [
                'attempt_no' => (int) $row->attempt_no,
                'sent' => (int) $row->sent,
                'opened' => (int) $row->opened,
                'clicked' => (int) $row->clicked,
                'recovered' => (int) $row->recovered,
                'revenue' => Decimal::toApi((string) $row->revenue),
                'rate' => CampaignTotals::rate((int) $row->recovered, (int) $row->sent),
            ])->values()->all())->all();
    }

    public function revenue(?string $flowId = null): string
    {
        return (string) Decimal::toApi((string) DB::table('mkt_recovery_attempts as a')->join('booking_reservations as r', 'r.id', '=', 'a.recovered_reservation_id')
            ->where('a.status', 'recuperado')->when($flowId, fn ($query, string $id) => $query->where('a.flow_id', $id))->selectRaw('coalesce(sum('.self::PEN.'), 0) as total')->value('total'));
    }

    private function carts(): array
    {
        $idle = Carbon::now()->subMinutes($this->measurement->cartAbandonedMinutes());
        $row = DB::table('channel_web_carts as w')
            ->whereExists(fn ($query) => $query->from('channel_web_cart_items as i')->whereColumn('i.cart_id', 'w.id'))
            ->where(fn ($query) => $query->whereIn('w.status', ['abandonado', 'expirado'])
                ->orWhere(fn ($active) => $active->where('w.status', 'activo')->where('w.last_activity_at', '<=', $idle))
                ->orWhereExists(fn ($attempts) => $attempts->from('mkt_recovery_attempts as a')->whereColumn('a.cart_id', 'w.id')))
            ->selectRaw('count(*) as abandoned, count(w.crm_client_id) as identified')->first();

        return [...$this->stage('cart_id', (int) ($row->abandoned ?? 0), (int) ($row->identified ?? 0))];
    }

    private function quotes(): array
    {
        $row = DB::table('quote_quotes as q')->whereNull('q.deleted_at')
            ->where(fn ($query) => $query->where(fn ($waiting) => $waiting->whereIn('q.status', RecoveryDispatcher::QUOTE_WAITING)->where('q.valid_until', '>=', Carbon::today()->toDateString()))
                ->orWhereExists(fn ($attempts) => $attempts->from('mkt_recovery_attempts as a')->whereColumn('a.quote_id', 'q.id')))
            ->selectRaw('count(*) as abandoned, count(q.client_id) as identified')->first();

        return [...$this->stage('quote_id', (int) ($row->abandoned ?? 0), (int) ($row->identified ?? 0))];
    }

    private function stage(string $column, int $abandoned, int $identified): array
    {
        $row = DB::table('mkt_recovery_attempts as a')->leftJoin('booking_reservations as r', 'r.id', '=', 'a.recovered_reservation_id')->whereNotNull("a.{$column}")
            ->selectRaw("count(distinct a.{$column}) filter (where a.sent_at is not null or a.status in ('enviado','recuperado')) as contacted, count(distinct a.{$column}) filter (where a.opened_at is not null) as opened, count(distinct a.{$column}) filter (where a.clicked_at is not null) as clicked, count(distinct a.{$column}) filter (where a.status = 'recuperado') as recovered, coalesce(sum(".self::PEN.") filter (where a.status = 'recuperado'), 0) as revenue")
            ->first();
        $contacted = (int) ($row->contacted ?? 0);
        $recovered = (int) ($row->recovered ?? 0);

        return [
            'abandoned' => $abandoned,
            'identified' => $identified,
            'contacted' => $contacted,
            'opened' => (int) ($row->opened ?? 0),
            'clicked' => (int) ($row->clicked ?? 0),
            'recovered' => $recovered,
            'revenue' => Decimal::toApi((string) ($row->revenue ?? '0')),
            'rates' => [
                'identify' => CampaignTotals::rate($identified, $abandoned),
                'contact' => CampaignTotals::rate($contacted, $identified),
                'recovery' => CampaignTotals::rate($recovered, $contacted),
                'overall' => CampaignTotals::rate($recovered, $abandoned),
            ],
        ];
    }
}
