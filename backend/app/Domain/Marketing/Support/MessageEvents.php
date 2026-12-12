<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MessageEvents
{
    public const TABLES = ['automation' => 'mkt_automation_enrollments', 'recovery' => 'mkt_recovery_attempts'];

    public function __construct(private readonly DeliveryReceipts $receipts, private readonly MarketingMeasurement $measurement) {}

    public function log(string $source, string $messageId, string $event, CarbonInterface $at, array $extra = []): void
    {
        DB::table('mkt_tracking_events')->insert([
            'id' => (string) Str::uuid7(),
            'source' => $source,
            'message_id' => $messageId,
            'event' => $event,
            'link_index' => $extra['link_index'] ?? null,
            'automated' => (bool) ($extra['automated'] ?? false),
            'origin' => $extra['origin'] ?? 'propio',
            'detail' => isset($extra['detail']) ? mb_substr((string) $extra['detail'], 0, 300) : null,
            'occurred_at' => $at,
        ]);
    }

    public function open(string $source, string $messageId, bool $automated, CarbonInterface $at): bool
    {
        if (! $this->exists($source, $messageId)) {
            return false;
        }

        $this->log($source, $messageId, 'open', $at, ['automated' => $automated]);

        if ($automated && ! $this->measurement->countsAutomatedOpens()) {
            return true;
        }

        $source === 'campaign' ? $this->receipts->track($messageId, 'opened', $at) : $this->stamp($source, $messageId, ['opened_at'], $at);

        return true;
    }

    public function click(string $source, string $messageId, int $index, bool $automated, CarbonInterface $at): ?string
    {
        $target = $this->target($source, $messageId, $index);

        if ($target === null) {
            return null;
        }

        $this->log($source, $messageId, 'click', $at, ['automated' => $automated, 'link_index' => $index]);

        if (! $automated || $this->measurement->countsAutomatedOpens()) {
            $source === 'campaign' ? $this->receipts->track($messageId, 'clicked', $at) : $this->stamp($source, $messageId, ['opened_at', 'clicked_at'], $at);
        }

        return $target;
    }

    public function stamp(string $source, string $messageId, array $columns, CarbonInterface $at): void
    {
        $table = self::TABLES[$source];
        $row = DB::table($table)->where('id', $messageId)->first();

        if ($row === null) {
            return;
        }

        $values = collect([...$columns, 'delivered_at'])->unique()->filter(fn (string $column): bool => property_exists($row, $column) && $row->{$column} === null)->mapWithKeys(fn (string $column): array => [$column => $at])->all();

        if ($source === 'automation' && ($row->delivery_status ?? null) === 'enviado') {
            $values['delivery_status'] = 'entregado';
        }

        if ($values !== []) {
            DB::table($table)->where('id', $messageId)->update($source === 'recovery' ? [...$values, 'updated_at' => now()] : $values);
        }
    }

    private function exists(string $source, string $messageId): bool
    {
        if ($source === 'campaign') {
            return DB::table('mkt_campaign_recipients as r')->join('mkt_campaigns as c', 'c.id', '=', 'r.campaign_id')->where('r.id', $messageId)->where('c.channel', 'email')->exists();
        }

        return DB::table(self::TABLES[$source])->where('id', $messageId)->exists();
    }

    private function target(string $source, string $messageId, int $index): ?string
    {
        if ($source === 'campaign') {
            $body = DB::table('mkt_campaign_recipients as r')->join('mkt_campaigns as c', 'c.id', '=', 'r.campaign_id')->where('r.id', $messageId)->where('c.channel', 'email')->value('c.body');

            return $body === null ? null : (CampaignTracking::links((string) $body)[$index] ?? null);
        }

        $links = DB::table(self::TABLES[$source])->where('id', $messageId)->value('links');
        $links = is_string($links) ? (array) json_decode($links, true) : [];
        $target = $links[$index] ?? null;

        return is_string($target) && preg_match('~^https?://~i', $target) === 1 ? $target : null;
    }
}
