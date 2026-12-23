<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Shared\Tenancy\Jobs\TenantAware;
use App\Domain\Tracking\Actions\ConversionWorkflow;
use App\Domain\Tracking\Support\TagScope;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

final class RecordSiteConversion implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    public int $tries = 3;

    public function __construct(public readonly string $event, public readonly string $eventId, public readonly array $data)
    {
        $this->onQueue('integrations');
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(ConversionWorkflow $conversions): void
    {
        if (! isset($this->data['order_id'])) {
            $conversions->record(TagScope::tenant(), $this->event, $this->eventId, $this->data['value'] ?? null, $this->data['currency'] ?? null, (bool) ($this->data['consent'] ?? false));

            return;
        }

        $order = DB::table('channel_ecom_orders')->where('id', $this->data['order_id'])->first(['id', 'code', 'status', 'total', 'currency', 'consents']);

        if ($order === null || ($this->event === 'compra' && $order->status !== 'confirmado')) {
            return;
        }

        $consents = (array) json_decode((string) $order->consents, true);
        $conversions->record(TagScope::tenant(), $this->event, $this->eventId, (string) $order->total, (string) $order->currency, ($consents['marketing_at'] ?? null) !== null, ['order_id' => $order->id, 'reference' => $order->code]);
    }
}
