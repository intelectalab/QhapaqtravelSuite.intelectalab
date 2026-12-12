<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use App\Domain\Shared\Money\Decimal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CampaignAttribution
{
    public const RESERVATION_EXCLUDED = ['borrador', 'cancelada'];

    public const ORDER_EXCLUDED = ['cancelado', 'expirado', 'pago_rechazado'];

    private const UNREACHED = ['fallido', 'rebotado'];

    private ?array $result = null;

    public function __construct(private readonly MarketingMeasurement $measurement) {}

    public function windowDays(): int
    {
        return $this->measurement->attributionDays();
    }

    public function for(string $campaignId): array
    {
        return $this->all()[$campaignId] ?? self::empty();
    }

    public function all(): array
    {
        return $this->result ??= $this->compute();
    }

    public static function empty(): array
    {
        return ['reservations' => 0, 'leads' => 0, 'promo_uses' => 0, 'revenue' => '0.00', 'items' => [], 'lead_items' => []];
    }

    private function compute(): array
    {
        $campaigns = DB::table('mkt_campaigns')->where('status', 'enviada')->whereNotNull('sent_at')->get(['id', 'sent_at', 'promo_code'])->keyBy('id');

        if ($campaigns->isEmpty()) {
            return [];
        }

        $days = $this->windowDays();
        $recipients = DB::table('mkt_campaign_recipients')->whereIn('campaign_id', $campaigns->keys())->whereNotIn('status', self::UNREACHED)->get(['campaign_id', 'subject_type', 'subject_id', 'address']);
        $clients = $this->clientsOf($recipients);
        $byClient = [];
        $byAddress = [];

        foreach ($recipients as $recipient) {
            $sent = Carbon::parse($campaigns[$recipient->campaign_id]->sent_at);
            $client = $clients["{$recipient->subject_type}:{$recipient->subject_id}"] ?? null;

            if ($client !== null) {
                $byClient[$client][] = ['campaign' => (string) $recipient->campaign_id, 'sent' => $sent];
            }

            if (str_contains((string) $recipient->address, '@')) {
                $byAddress[Str::lower(trim((string) $recipient->address))][] = ['campaign' => (string) $recipient->campaign_id, 'sent' => $sent];
            }
        }

        $result = $campaigns->map(fn (): array => ['items' => [], 'lead_items' => [], 'promo_uses' => 0, 'revenue' => BigDecimal::zero()])->all();
        $first = $campaigns->min('sent_at');

        $reservations = $byClient === [] ? collect() : DB::table('booking_reservations as r')->leftJoin('quote_quotes as q', 'q.id', '=', 'r.quote_id')
            ->whereNull('r.deleted_at')->whereNotIn('r.status', self::RESERVATION_EXCLUDED)->whereIn('r.client_id', array_keys($byClient))->where('r.created_at', '>', $first)
            ->orderBy('r.created_at')->get(['r.code', 'r.title', 'r.client_id', 'r.total_amount', 'r.fx_rate', 'r.created_at', 'q.created_at as quote_created_at']);

        foreach ($reservations as $reservation) {
            $at = Carbon::parse($reservation->created_at);
            $touch = $this->lastTouch($byClient[$reservation->client_id] ?? [], $at, $days);

            if ($touch === null || ($reservation->quote_created_at !== null && Carbon::parse($reservation->quote_created_at)->lt($touch['sent']))) {
                continue;
            }

            $pen = Decimal::round2(Decimal::of($reservation->total_amount)->multipliedBy(Decimal::of($reservation->fx_rate ?? '1')));
            $result[$touch['campaign']]['items'][] = ['code' => (string) $reservation->code, 'title' => (string) $reservation->title, 'total_pen' => (string) $pen, 'created_at' => $reservation->created_at];
            $result[$touch['campaign']]['revenue'] = $result[$touch['campaign']]['revenue']->plus($pen);
        }

        $leads = $byAddress === [] ? collect() : DB::table('crm_leads')->whereNull('deleted_at')->whereIn('email_norm', array_keys($byAddress))->where('created_at', '>', $first)
            ->orderBy('created_at')->get(['code', 'full_name', 'email_norm', 'created_at']);

        foreach ($leads as $lead) {
            $touch = $this->lastTouch($byAddress[(string) $lead->email_norm] ?? [], Carbon::parse($lead->created_at), $days);

            if ($touch !== null) {
                $result[$touch['campaign']]['lead_items'][] = ['code' => (string) $lead->code, 'name' => (string) $lead->full_name, 'created_at' => $lead->created_at];
            }
        }

        foreach ($campaigns->whereNotNull('promo_code') as $campaign) {
            $sent = Carbon::parse($campaign->sent_at);
            $result[$campaign->id]['promo_uses'] = DB::table('channel_ecom_orders')->whereRaw('upper(promo_code) = ?', [Str::upper((string) $campaign->promo_code)])
                ->whereNotIn('status', self::ORDER_EXCLUDED)->where('ordered_at', '>', $sent)->where('ordered_at', '<=', $sent->copy()->addDays($days))->count();
        }

        return collect($result)->map(fn (array $row): array => [
            'reservations' => count($row['items']),
            'leads' => count($row['lead_items']),
            'promo_uses' => $row['promo_uses'],
            'revenue' => (string) Decimal::round2($row['revenue']),
            'items' => $row['items'],
            'lead_items' => $row['lead_items'],
        ])->all();
    }

    private function lastTouch(array $touches, Carbon $at, int $days): ?array
    {
        $latest = collect($touches)->filter(fn (array $touch): bool => $touch['sent']->lt($at))->sortByDesc(fn (array $touch): int => $touch['sent']->getTimestamp())->first();

        return $latest !== null && $at->lte($latest['sent']->copy()->addDays($days)) ? $latest : null;
    }

    private function clientsOf(Collection $recipients): array
    {
        $map = [];
        $subscribers = DB::table('mkt_contacts_subscribers')->whereIn('id', $recipients->where('subject_type', 'subscriber')->pluck('subject_id')->unique())->whereNotNull('client_id')->pluck('client_id', 'id');
        $leads = DB::table('crm_leads')->whereIn('id', $recipients->where('subject_type', 'lead')->pluck('subject_id')->unique())->whereNotNull('converted_client_id')->pluck('converted_client_id', 'id');

        foreach ($recipients as $recipient) {
            $map["{$recipient->subject_type}:{$recipient->subject_id}"] = match ($recipient->subject_type) {
                'client' => (string) $recipient->subject_id,
                'subscriber' => isset($subscribers[$recipient->subject_id]) ? (string) $subscribers[$recipient->subject_id] : null,
                'lead' => isset($leads[$recipient->subject_id]) ? (string) $leads[$recipient->subject_id] : null,
                default => null,
            };
        }

        return $map;
    }
}
