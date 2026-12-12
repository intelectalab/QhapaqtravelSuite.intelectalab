<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CampaignTotals
{
    public function __construct(private readonly MarketingMeasurement $measurement) {}

    public static function rate(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    public function of(object $campaign, Collection $recipients, array $attribution): array
    {
        $events = DB::table('mkt_tracking_events')->where('source', 'campaign')->whereIn('message_id', $recipients->pluck('id'))
            ->selectRaw('event, automated, link_index, count(*) as total, count(distinct message_id) as people')->groupBy('event', 'automated', 'link_index')->get();
        $counts = $this->measurement->countsAutomatedOpens();
        $sum = fn (string $event, ?bool $automated = null, string $field = 'total'): int => (int) $events->where('event', $event)
            ->filter(fn (object $row): bool => $automated === null || (bool) $row->automated === $automated)->sum($field);
        $sent = $recipients->whereNotIn('status', ['pendiente', 'fallido'])->count();
        $delivered = $recipients->filter(fn (object $row): bool => $row->status === 'entregado' || $row->delivered_at !== null)->count();
        $opened = $recipients->whereNotNull('opened_at')->count();
        $clicked = $recipients->whereNotNull('clicked_at')->count();
        $tracked = DB::table('mkt_tracking_events')->where('source', 'campaign')->whereIn('message_id', $recipients->pluck('id'))->whereIn('event', ['open', 'click'])
            ->when(! $counts, fn ($query) => $query->where('automated', false))->distinct()->get(['event', 'message_id'])->groupBy('event')
            ->map(fn (Collection $rows): array => $rows->pluck('message_id')->map(fn ($id): string => (string) $id)->all());
        $untracked = fn (string $column, string $event): int => $recipients->whereNotNull($column)
            ->reject(fn (object $row): bool => in_array((string) $row->id, $tracked->get($event, []), true))->count();
        $untrackedOpens = $untracked('opened_at', 'open');
        $untrackedClicks = $untracked('clicked_at', 'click');
        $links = $campaign->channel === 'email' ? CampaignTracking::links((string) $campaign->body) : [];
        $clicksByLink = $events->where('event', 'click')->filter(fn (object $row): bool => $counts || ! (bool) $row->automated)->groupBy('link_index');

        return [
            'recipients' => $recipients->count(),
            'pending' => $recipients->where('status', 'pendiente')->count(),
            'sent' => $sent,
            'delivered' => $delivered,
            'failed' => $recipients->where('status', 'fallido')->count(),
            'bounced' => $recipients->where('status', 'rebotado')->count(),
            'complaints' => (int) $events->where('event', 'complaint')->sum('people'),
            'unsubscribed' => $recipients->whereNotNull('unsubscribed_at')->count(),
            'replied' => $recipients->whereNotNull('replied_at')->count(),
            'opens' => ['unique' => $opened, 'total' => ($counts ? $sum('open') : $sum('open', false)) + $untrackedOpens, 'automated' => $sum('open', true)],
            'clicks' => ['unique' => $clicked, 'total' => ($counts ? $sum('click') : $sum('click', false)) + $untrackedClicks, 'automated' => $sum('click', true), 'without_link' => $untrackedClicks],
            'links' => collect($links)->map(fn (string $url, int $index): array => [
                'url' => $url,
                'total' => (int) $clicksByLink->get($index, collect())->sum('total'),
                'people' => (int) $clicksByLink->get($index, collect())->max('people'),
            ])->values()->all(),
            'rates' => [
                'delivery' => self::rate($delivered, $sent),
                'open' => self::rate($opened, $delivered),
                'click' => self::rate($clicked, $delivered),
                'click_to_open' => self::rate($clicked, $opened),
                'unsubscribe' => self::rate($recipients->whereNotNull('unsubscribed_at')->count(), $delivered),
                'conversion' => self::rate($attribution['reservations'], $delivered),
            ],
            'tracked' => $events->whereIn('event', ['open', 'click'])->isNotEmpty() || $opened > 0,
            'window_days' => $this->measurement->attributionDays(),
            'automated_opens' => $this->measurement->values()['automated_opens'],
        ];
    }
}
