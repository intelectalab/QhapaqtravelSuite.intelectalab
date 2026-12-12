<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use App\Domain\Shared\Money\Decimal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AutomationMetrics
{
    public function __construct(private readonly MarketingMeasurement $measurement) {}

    public function all(Collection $automations): array
    {
        $enrollments = DB::table('mkt_automation_enrollments')->whereIn('automation_id', $automations->pluck('id'))
            ->get(['id', 'automation_id', 'subject_type', 'subject_id', 'ref_type', 'ref_id', 'status', 'processed_at', 'delivery_status', 'delivered_at', 'opened_at', 'clicked_at'])
            ->groupBy('automation_id');
        $clients = $this->clients($enrollments->flatten(1));
        $reservations = $clients === [] ? collect() : DB::table('booking_reservations')->whereNull('deleted_at')->whereNotIn('status', CampaignAttribution::RESERVATION_EXCLUDED)
            ->whereIn('client_id', array_values(array_unique($clients)))->orderBy('created_at')->get(['id', 'code', 'client_id', 'total_amount', 'fx_rate', 'created_at'])->groupBy('client_id');
        $surveys = DB::table('crm_surveys')->whereIn('reservation_id', $enrollments->flatten(1)->where('ref_type', 'reservation')->pluck('ref_id')->unique())->pluck('reservation_id')->flip();
        $days = $this->measurement->attributionDays();

        return $automations->mapWithKeys(function (object $automation) use ($enrollments, $clients, $reservations, $surveys, $days): array {
            $rows = $enrollments->get($automation->id, collect());
            $sent = $rows->where('status', 'enviado');
            $measured = $sent->whereNotNull('delivery_status');
            $delivered = $measured->filter(fn (object $row): bool => $row->delivered_at !== null || $row->delivery_status === 'entregado')->count();
            $opened = $measured->whereNotNull('opened_at')->count();
            $clicked = $measured->whereNotNull('clicked_at')->count();
            $commercial = $automation->purpose === 'comercial';
            $converted = [];
            $revenue = BigDecimal::zero();

            if ($commercial) {
                foreach ($sent as $row) {
                    $client = $clients["{$row->subject_type}:{$row->subject_id}"] ?? null;
                    $from = Carbon::parse($row->processed_at);
                    $match = $client === null ? null : $reservations->get($client, collect())->first(fn (object $reservation): bool => Carbon::parse($reservation->created_at)->gt($from) && Carbon::parse($reservation->created_at)->lte($from->copy()->addDays($days)));

                    if ($match !== null && ! isset($converted[$match->id])) {
                        $converted[$match->id] = true;
                        $revenue = $revenue->plus(Decimal::round2(Decimal::of($match->total_amount)->multipliedBy(Decimal::of($match->fx_rate ?? '1'))));
                    }
                }
            }

            $responses = $automation->key === 'survey' ? $sent->filter(fn (object $row): bool => $row->ref_type === 'reservation' && $surveys->has($row->ref_id))->count() : null;

            return [$automation->id => [
                'enrolled' => $rows->count(),
                'sent' => $sent->count(),
                'suppressed' => $rows->where('status', 'suprimido')->count(),
                'measured' => $measured->count(),
                'delivered' => $delivered,
                'opened' => $opened,
                'clicked' => $clicked,
                'bounced' => $measured->where('delivery_status', 'rebotado')->count(),
                'failed' => $measured->where('delivery_status', 'fallido')->count(),
                'conversions' => $commercial ? count($converted) : null,
                'revenue' => $commercial ? (string) Decimal::round2($revenue) : null,
                'responses' => $responses,
                'rates' => [
                    'open' => CampaignTotals::rate($opened, $delivered),
                    'click' => CampaignTotals::rate($clicked, $delivered),
                    'conversion' => $commercial ? CampaignTotals::rate(count($converted), $sent->count()) : null,
                    'response' => $responses === null ? null : CampaignTotals::rate($responses, $sent->count()),
                ],
                'since' => $measured->min('processed_at'),
            ]];
        })->all();
    }

    public static function summary(array $metrics): array
    {
        $rows = collect($metrics);
        $delivered = (int) $rows->sum('delivered');
        $sent = (int) $rows->sum('sent');
        $conversions = (int) $rows->sum(fn (array $row): int => (int) $row['conversions']);

        return [
            'sent' => $sent,
            'suppressed' => (int) $rows->sum('suppressed'),
            'delivered' => $delivered,
            'opened' => (int) $rows->sum('opened'),
            'clicked' => (int) $rows->sum('clicked'),
            'bounced' => (int) $rows->sum('bounced'),
            'conversions' => $conversions,
            'revenue' => (string) Decimal::round2($rows->reduce(fn (BigDecimal $carry, array $row): BigDecimal => $carry->plus($row['revenue'] ?? '0'), BigDecimal::zero())),
            'rates' => [
                'open' => CampaignTotals::rate((int) $rows->sum('opened'), $delivered),
                'click' => CampaignTotals::rate((int) $rows->sum('clicked'), $delivered),
                'conversion' => CampaignTotals::rate($conversions, (int) $rows->filter(fn (array $row): bool => $row['conversions'] !== null)->sum('sent')),
            ],
        ];
    }

    private function clients(Collection $enrollments): array
    {
        $subscribers = DB::table('mkt_contacts_subscribers')->whereIn('id', $enrollments->where('subject_type', 'subscriber')->pluck('subject_id')->unique())->whereNotNull('client_id')->pluck('client_id', 'id');
        $leads = DB::table('crm_leads')->whereIn('id', $enrollments->where('subject_type', 'lead')->pluck('subject_id')->unique())->whereNotNull('converted_client_id')->pluck('converted_client_id', 'id');
        $map = [];

        foreach ($enrollments as $row) {
            $client = match ($row->subject_type) {
                'client' => (string) $row->subject_id,
                'subscriber' => isset($subscribers[$row->subject_id]) ? (string) $subscribers[$row->subject_id] : null,
                'lead' => isset($leads[$row->subject_id]) ? (string) $leads[$row->subject_id] : null,
                default => null,
            };

            if ($client !== null) {
                $map["{$row->subject_type}:{$row->subject_id}"] = $client;
            }
        }

        return $map;
    }
}
