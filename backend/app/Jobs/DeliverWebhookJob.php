<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Admin\Actions\ManageWebhookDeliveries;
use App\Domain\Admin\Support\HookSubscriptions;
use App\Domain\Admin\Support\StaffNotices;
use App\Domain\Shared\Tenancy\Jobs\RestoreTenantContext;
use App\Domain\Shared\Tenancy\Jobs\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

final class DeliverWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public const BACKOFF = [60, 300, 1800, 7200, 21600, 86400];

    public int $tries = 6;

    public int $timeout = 60;

    public function __construct(public readonly string $deliveryId)
    {
        $this->onQueue('integrations');
    }

    public function middleware(): array
    {
        return [new RestoreTenantContext];
    }

    public function handle(ManageWebhookDeliveries $deliveries, StaffNotices $notices): void
    {
        $delivery = DB::table('integration_webhook_deliveries')->where('id', $this->deliveryId)->first(['id', 'code', 'webhook_id', 'event_type', 'event_id', 'payload', 'attempt', 'status']);

        if ($delivery === null || ! in_array($delivery->status, ['pending', 'retrying'], true)) {
            return;
        }

        $hook = DB::table('integration_webhooks')->where('id', $delivery->webhook_id)->lockForUpdate()->first();

        if ($hook === null || $hook->status !== 'active') {
            DB::table('integration_webhook_deliveries')->where('id', $delivery->id)->update(['status' => 'failed', 'next_retry_at' => null, 'error' => 'El webhook no está activo.']);

            return;
        }

        if (! HookSubscriptions::isLive($hook)) {
            DB::table('integration_webhook_deliveries')->where('id', $delivery->id)->update(['status' => 'failed', 'next_retry_at' => null, 'error' => 'La clave o la aplicación que suscribió el webhook ya no es válida.']);

            return;
        }

        $attempt = (int) $delivery->attempt + 1;
        $sent = $deliveries->transmit($hook, (string) $delivery->event_type, (string) $delivery->event_id, (string) $delivery->code, (string) $delivery->payload);
        $disabled = $deliveries->recordOutcome($hook, $sent['ok'], $sent['http']);
        $retry = ! $sent['ok'] && ! $disabled && $attempt < $this->tries;
        $delay = $retry ? self::BACKOFF[$attempt - 1] : null;

        DB::table('integration_webhook_deliveries')->where('id', $delivery->id)->update([
            'attempt' => $attempt,
            'status' => $sent['ok'] ? 'delivered' : ($retry ? 'retrying' : 'failed'),
            'http_status' => $sent['http'],
            'duration_ms' => $sent['ms'],
            'response_excerpt' => $sent['excerpt'],
            'error' => $sent['error'],
            'next_retry_at' => $delay === null ? null : now()->addSeconds($delay),
        ]);

        if ($disabled) {
            $notices->toRoles(['tenant_admin'], 'webhook.deshabilitado', "El webhook {$hook->code} se deshabilitó", "Tras varios intentos fallidos dejamos de enviar eventos a {$hook->url}. Revísalo y reactívalo desde Administración, API e integraciones.", 'Webhook', (string) $hook->id);
        }

        if ($delay !== null) {
            $this->release($delay);
        }
    }
}
