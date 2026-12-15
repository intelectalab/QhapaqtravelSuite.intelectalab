<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Crm\Support\CommercialWebhooks;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class HookSubscriptions
{
    public const ORIGINS = ['api' => 'API', 'zapier' => 'Zapier', 'make' => 'Make'];

    private const SAMPLE_LIMIT = 3;

    private const SAMPLE_SOURCES = [
        'lead.created' => ['crm_leads', ['nuevo', 'contactado', 'calificado', 'convertido', 'descartado'], 'status'],
        'lead.assigned' => ['crm_leads', null, 'owner_id'],
        'lead.qualified' => ['crm_leads', ['calificado'], 'status'],
        'lead.converted' => ['crm_leads', ['convertido'], 'status'],
        'lead.discarded' => ['crm_leads', ['descartado'], 'status'],
        'opportunity.stage_changed' => ['crm_opportunities', null, 'stage'],
        'opportunity.won' => ['crm_opportunities', ['ganada'], 'stage'],
        'opportunity.lost' => ['crm_opportunities', ['perdida'], 'stage'],
        'quote.sent' => ['quote_quotes', ['enviada', 'vista', 'negociacion'], 'status'],
        'quote.approved' => ['quote_quotes', ['aprobada', 'convertida'], 'status'],
    ];

    public function __construct(private readonly TenantContext $context, private readonly CommercialWebhooks $commercial) {}

    public static function live(Collection $hooks): Collection
    {
        $platform = DB::connection('pgsql_platform');
        $keyIds = $hooks->pluck('api_key_id')->filter()->unique()->values();
        $clientIds = $hooks->pluck('oauth_client_id')->filter()->unique()->values();
        $keys = $keyIds->isEmpty() ? collect() : $platform->table('integration_api_keys')->whereIn('id', $keyIds->all())->where('status', 'active')
            ->where(fn (Builder $expiry) => $expiry->whereNull('expires_at')->orWhere('expires_at', '>=', Carbon::now('America/Lima')->toDateString()))
            ->get(['id', 'tenant_id'])->map(fn (object $row): string => "{$row->tenant_id}:{$row->id}");
        $clients = $clientIds->isEmpty() ? collect() : $platform->table('integration_oauth_apps as a')->join('oauth_clients as c', 'c.id', '=', 'a.client_id')
            ->join('integration_oauth_tokens as t', fn ($join) => $join->on('t.client_id', '=', 'a.client_id')->on('t.tenant_id', '=', 'a.tenant_id'))
            ->whereIn('a.client_id', $clientIds->all())->where('a.status', 'active')->where('c.revoked', false)->whereNull('t.revoked_at')
            ->where(fn (Builder $valid) => $valid->where('t.expires_at', '>', now())->orWhere('t.refresh_expires_at', '>', now()))
            ->distinct()->get(['a.client_id', 'a.tenant_id'])->map(fn (object $row): string => "{$row->tenant_id}:{$row->client_id}");

        return $hooks->filter(fn (object $hook): bool => ($hook->api_key_id === null || $keys->contains("{$hook->tenant_id}:{$hook->api_key_id}"))
            && ($hook->oauth_client_id === null || $clients->contains("{$hook->tenant_id}:{$hook->oauth_client_id}")))->values();
    }

    public static function isLive(object $hook): bool
    {
        return self::live(collect([$hook]))->isNotEmpty();
    }

    public function samples(string $event): array
    {
        $delivered = DB::table('integration_webhook_deliveries')->where('event_type', $event)->where('manual', false)->orderByDesc('created_at')->limit(self::SAMPLE_LIMIT)->pluck('payload')
            ->map(fn (string $payload): array => (array) json_decode($payload, true))->filter(fn (array $payload): bool => isset($payload['data']))->values();

        if ($delivered->isNotEmpty()) {
            return $delivered->all();
        }

        $source = self::SAMPLE_SOURCES[$event] ?? null;

        if ($source === null) {
            return [];
        }

        [$table, $values, $column] = $source;
        $query = DB::table($table)->whereNull('deleted_at')->orderByDesc('created_at')->limit(self::SAMPLE_LIMIT);
        $values === null ? $query->whereNotNull($column) : $query->whereIn($column, $values);

        return $query->pluck('id')->map(function (string $id) use ($event, $table): ?array {
            $data = match ($table) {
                'crm_leads' => $this->commercial->leadData($id),
                'crm_opportunities' => $this->commercial->opportunityData($id),
                default => $this->commercial->quoteData($id),
            };

            return $data === null ? null : [
                'id' => 'evt_muestra_'.strtolower((string) $data['code']),
                'type' => $event,
                'api_version' => ApiDirectory::API_VERSION,
                'created_at' => now()->toIso8601String(),
                'tenant_id' => $this->context->idOrFail(),
                'sample' => true,
                'data' => $data,
            ];
        })->filter()->values()->all();
    }
}
