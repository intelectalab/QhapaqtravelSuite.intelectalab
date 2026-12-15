<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Marketing\Support\Attribution;
use App\Domain\Shared\Outbox\OutboxWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CommercialWebhooks
{
    public const DISCARD_STEPS = [2 => 'nuevo', 4 => 'contactado', 6 => 'calificado'];

    private const CLOSED = ['ganada' => 'opportunity.won', 'perdida' => 'opportunity.lost'];

    public function __construct(private readonly OutboxWriter $outbox, private readonly CrmCatalog $catalog) {}

    public function lead(string $type, string $leadId, array $extra = []): void
    {
        if (! self::subscribed($type)) {
            return;
        }

        $data = $this->leadData($leadId);

        if ($data !== null) {
            $this->outbox->add('crm_lead', $leadId, $type, [...$data, ...$extra]);
        }
    }

    public function stage(string $opportunityId, string $from, string $to): void
    {
        foreach (array_filter(['opportunity.stage_changed', self::CLOSED[$to] ?? null]) as $type) {
            if (! self::subscribed($type)) {
                continue;
            }

            $data = $this->opportunityData($opportunityId);

            if ($data !== null) {
                $this->outbox->add('crm_opportunity', $opportunityId, $type, [...$data, 'previous_stage' => $this->stageRef($from)]);
            }
        }
    }

    public function quote(string $type, string $quoteId, array $extra = []): void
    {
        if (! self::subscribed($type)) {
            return;
        }

        $data = $this->quoteData($quoteId);

        if ($data !== null) {
            $this->outbox->add('quote', $quoteId, $type, [...$data, ...$extra]);
        }
    }

    public static function subscribed(string $type): bool
    {
        return DB::table('integration_webhooks')->where('status', 'active')->whereNull('deleted_at')->whereRaw('events @> ARRAY[?]::text[]', [$type])->exists();
    }

    public function leadData(string $leadId): ?array
    {
        $lead = DB::table('crm_leads as l')
            ->leftJoin('iam_users as u', 'u.id', '=', 'l.owner_id')
            ->leftJoin('catalog_products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('crm_clients as c', 'c.id', '=', 'l.converted_client_id')
            ->leftJoin('crm_opportunities as o', 'o.id', '=', 'l.converted_opportunity_id')
            ->where('l.id', $leadId)
            ->first(['l.*', 'u.name as owner_name', 'u.email as owner_email', 'p.code as product_code', 'p.name as product_name', 'c.code as client_code', 'o.code as opportunity_code']);

        if ($lead === null) {
            return null;
        }

        return [
            'code' => $lead->code,
            'status' => $lead->status,
            'name' => $lead->full_name,
            'given_names' => $lead->given_names,
            'paternal_surname' => $lead->paternal_surname,
            'maternal_surname' => $lead->maternal_surname,
            'company' => $lead->company,
            'email' => $lead->email,
            'phone' => $lead->phone_norm ?? $lead->phone,
            'interest' => $this->ref('lead_interest', $lead->interest_code),
            'destination' => $lead->destination_label,
            'product' => $lead->product_code ? ['code' => $lead->product_code, 'name' => $lead->product_name] : null,
            'travel_date' => $lead->travel_date,
            'pax' => (int) $lead->pax,
            'score' => (int) $lead->score,
            'owner' => $lead->owner_id ? ['name' => $lead->owner_name, 'email' => $lead->owner_email] : null,
            'origin' => $this->origin($lead->channel_code, $lead->source_code, $lead->attribution),
            'duplicate_of' => $lead->duplicate_of_type ? ['type' => $lead->duplicate_of_type, 'code' => $this->duplicateCode((string) $lead->duplicate_of_type, (string) $lead->duplicate_of_id)] : null,
            'converted' => $lead->converted_at ? ['client' => $lead->client_code, 'opportunity' => $lead->opportunity_code, 'at' => $this->iso($lead->converted_at)] : null,
            'discarded' => $lead->discarded_at ? [
                'reason' => $this->ref('discard_reason', $lead->discard_reason_code),
                'detail' => $lead->discard_detail,
                'step' => (int) $lead->discarded_at_step,
                'step_status' => self::DISCARD_STEPS[(int) $lead->discarded_at_step] ?? null,
                'at' => $this->iso($lead->discarded_at),
            ] : null,
            'created_at' => $this->iso($lead->created_at),
        ];
    }

    public function opportunityData(string $opportunityId): ?array
    {
        $row = DB::table('crm_opportunities as o')
            ->leftJoin('crm_clients as c', 'c.id', '=', 'o.client_id')
            ->leftJoin('iam_users as u', 'u.id', '=', 'o.owner_id')
            ->leftJoin('crm_leads as l', 'l.id', '=', 'o.lead_id')
            ->leftJoin('catalog_products as p', 'p.id', '=', 'o.product_id')
            ->where('o.id', $opportunityId)
            ->first(['o.*', 'c.code as client_code', 'c.name as client_name', 'c.email as client_email', 'u.name as owner_name', 'u.email as owner_email', 'l.code as lead_code', 'l.channel_code', 'l.source_code', 'p.code as product_code', 'p.name as product_name']);

        if ($row === null) {
            return null;
        }

        return [
            'code' => $row->code,
            'title' => $row->title,
            'stage' => $this->stageRef((string) $row->stage),
            'amount' => $row->amount !== null ? number_format((float) $row->amount, 2, '.', '') : null,
            'currency' => $row->currency,
            'probability' => (int) $row->probability,
            'expected_close_date' => $row->expected_close_date,
            'closed_at' => $row->closed_at,
            'destination' => $row->destination_label,
            'pax' => $row->pax !== null ? (int) $row->pax : null,
            'product' => $row->product_code ? ['code' => $row->product_code, 'name' => $row->product_name] : null,
            'client' => $row->client_code ? ['code' => $row->client_code, 'name' => $row->client_name, 'email' => $row->client_email] : null,
            'owner' => $row->owner_id ? ['name' => $row->owner_name, 'email' => $row->owner_email] : null,
            'lead' => $row->lead_code,
            'lost' => $row->lost_reason_code ? [
                'reason' => $this->ref('lost_reason', $row->lost_reason_code),
                'detail' => $row->lost_detail,
                'at_stage' => $row->lost_at_stage ? $this->stageRef((string) $row->lost_at_stage) : null,
            ] : null,
            'origin' => $this->origin($row->channel_code, $row->source_code, $row->attribution),
        ];
    }

    public function quoteData(string $quoteId): ?array
    {
        $row = DB::table('quote_quotes as q')
            ->leftJoin('quote_versions as v', 'v.id', '=', 'q.current_version_id')
            ->leftJoin('crm_clients as c', 'c.id', '=', 'q.client_id')
            ->leftJoin('crm_opportunities as o', 'o.id', '=', 'q.opportunity_id')
            ->leftJoin('iam_users as u', 'u.id', '=', 'q.owner_id')
            ->where('q.id', $quoteId)
            ->first(['q.code', 'q.title', 'q.status', 'q.current_version_no', 'q.currency', 'q.valid_until', 'q.travel_from', 'q.travel_to', 'q.pax_adt', 'q.pax_chd', 'q.pax_inf', 'q.approved_at', 'q.approved_by_name', 'q.approval_channel', 'q.created_at', 'v.grand_total', 'c.code as client_code', 'c.name as client_name', 'c.email as client_email', 'o.code as opportunity_code', 'u.name as owner_name', 'u.email as owner_email']);

        if ($row === null) {
            return null;
        }

        return [
            'code' => $row->code,
            'title' => $row->title,
            'status' => $row->status,
            'version' => (int) $row->current_version_no,
            'total' => $row->grand_total !== null ? number_format((float) $row->grand_total, 2, '.', '') : null,
            'currency' => $row->currency,
            'valid_until' => $row->valid_until,
            'travel_from' => $row->travel_from,
            'travel_to' => $row->travel_to,
            'pax' => ['adults' => (int) $row->pax_adt, 'children' => (int) $row->pax_chd, 'infants' => (int) $row->pax_inf],
            'client' => $row->client_code ? ['code' => $row->client_code, 'name' => $row->client_name, 'email' => $row->client_email] : null,
            'opportunity' => $row->opportunity_code,
            'owner' => $row->owner_name ? ['name' => $row->owner_name, 'email' => $row->owner_email] : null,
            'approval' => $row->approved_at ? ['at' => $this->iso($row->approved_at), 'by' => $row->approved_by_name, 'channel' => $row->approval_channel] : null,
        ];
    }

    private function origin(?string $channel, ?string $source, mixed $attribution): array
    {
        $touches = Attribution::decode($attribution);
        $last = $touches['last'] ?? null;

        return [
            'channel' => $this->ref('lead_channel', $channel),
            'source' => $this->ref('lead_source', $source),
            'utm_source' => $last['source'] ?? null,
            'utm_medium' => $last['medium'] ?? null,
            'utm_campaign' => $last['campaign'] ?? null,
            'utm_term' => $last['term'] ?? null,
            'utm_content' => $last['content'] ?? null,
            'click_id_type' => $last['click'] ?? null,
            'referrer' => $last['referrer'] ?? null,
            'landing' => $last['landing'] ?? null,
            'first_touch' => $touches['first'] ?? null,
            'last_touch' => $last,
        ];
    }

    private function ref(string $kind, ?string $code): ?array
    {
        return $code === null ? null : ['code' => $code, 'label' => $this->catalog->label($kind, $code)];
    }

    private function stageRef(string $code): array
    {
        return ['code' => $code, 'label' => (string) (DB::table('crm_pipeline_stages')->where('code', $code)->value('name') ?? $code)];
    }

    private function duplicateCode(string $type, string $id): ?string
    {
        $table = $type === 'lead' ? 'crm_leads' : 'crm_clients';

        return DB::table($table)->where('id', $id)->value('code');
    }

    private function iso(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse((string) $value)->utc()->toIso8601String();
    }
}
