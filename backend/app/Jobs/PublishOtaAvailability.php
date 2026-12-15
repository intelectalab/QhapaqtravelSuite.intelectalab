<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Growth\Ota\OtaAvailabilitySync;
use Illuminate\Support\Facades\DB;

final class PublishOtaAvailability extends TenantJob
{
    public const QUEUE = 'integrations';

    protected function run(): string
    {
        if (! DB::table('channel_ota_connections')->whereIn('status', ['conectado', 'error'])->where('sync_availability', true)->exists()) {
            return 'Sin OTAs conectadas';
        }

        $results = app(OtaAvailabilitySync::class)->push();
        $failed = array_filter($results, fn (array $result): bool => ! $result['ok']);
        $summary = self::summary([
            self::plural(count($results) - count($failed), 'OTA al día', 'OTAs al día'),
            $failed === [] ? null : self::plural(count($failed), 'OTA con error', 'OTAs con error').': '.implode(', ', array_keys($failed)),
        ], 'Disponibilidad publicada');

        return $failed === [] ? $summary : $this->warn($summary);
    }
}
