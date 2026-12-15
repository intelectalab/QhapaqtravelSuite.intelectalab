<?php

declare(strict_types=1);

namespace App\Domain\Admin\Listeners;

use App\Domain\Admin\Actions\ManageWebhookDeliveries;
use App\Domain\Admin\Support\ApiDirectory;
use App\Domain\Admin\Support\HookSubscriptions;
use App\Domain\Shared\Outbox\OutboxMessagePublished;
use App\Jobs\DeliverWebhookJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class QueueWebhookDeliveries
{
    public const ALIASES = [
        'InvoiceAccepted' => 'invoice.issued',
        'PaymentConfirmed' => 'payment.applied',
    ];

    private const PRIVATE_FIELDS = '/cost|margin|profit|costo|margen|utilidad/i';

    public function __construct(private readonly ManageWebhookDeliveries $deliveries) {}

    public function handle(OutboxMessagePublished $message): void
    {
        $type = self::type($message->event);

        if ($type === null) {
            return;
        }

        $hooks = HookSubscriptions::live(DB::table('integration_webhooks')->where('status', 'active')->whereNull('deleted_at')
            ->whereRaw('events @> ARRAY[?]::text[]', [$type])->orderBy('code')->get(['id', 'tenant_id', 'api_version', 'api_key_id', 'oauth_client_id']));

        foreach ($hooks as $hook) {
            $id = (string) Str::uuid7();
            $eventId = 'evt_'.Str::lower(Str::random(16));
            $payload = [
                'id' => $eventId,
                'type' => $type,
                'api_version' => $hook->api_version,
                'created_at' => now()->toIso8601String(),
                'tenant_id' => $message->tenantId,
                'data' => self::publicData($message->payload),
            ];
            DB::table('integration_webhook_deliveries')->insert([
                'id' => $id,
                'code' => $this->deliveries->nextCode(),
                'webhook_id' => $hook->id,
                'event_type' => $type,
                'event_id' => $eventId,
                'entity_code' => self::entity($message),
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'attempt' => 0,
                'status' => 'pending',
                'manual' => false,
                'created_at' => now(),
            ]);
            dispatch((new DeliverWebhookJob($id))->forTenant($message->tenantId))->afterCommit();
        }
    }

    public static function type(string $event): ?string
    {
        $type = self::ALIASES[$event] ?? (str_contains($event, '.') ? $event : Str::of($event)->snake()->replaceFirst('_', '.')->value());

        return isset(ApiDirectory::EVENTS[$type]) ? $type : null;
    }

    public static function publicData(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if ($key === 'correlation_id' || (is_string($key) && preg_match(self::PRIVATE_FIELDS, $key) === 1)) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::publicData($value) : $value;
        }

        return $clean;
    }

    private static function entity(OutboxMessagePublished $message): ?string
    {
        $code = $message->payload['code'] ?? $message->payload['reservation_code'] ?? $message->payload['quote_code'] ?? null;

        return is_string($code) ? mb_substr($code, 0, 40) : null;
    }
}
