<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Admin\Actions\RequestTenantBackup;
use App\Domain\Admin\Support\TenantBackupSchedule;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RunScheduledTenantBackups extends TenantJob
{
    public const QUEUE = 'reports';

    public const WINDOW_MINUTES = 60;

    protected function run(): string
    {
        $schedule = app(TenantBackupSchedule::class);
        $now = CarbonImmutable::now(app(TenantContext::class)->timezone());
        $due = $schedule->lastDue($now);

        if ($due === null) {
            return 'Programación desactivada';
        }

        if ($now->diffInMinutes($due, true) > self::WINDOW_MINUTES) {
            return 'Aún no toca: próximo '.$schedule->nextRun($now)?->format('d/m/Y H:i');
        }

        if (DB::table('tenant_backups')->where('trigger', 'programado')->where('created_at', '>=', $due)->exists()) {
            return 'El respaldo programado ya se pidió';
        }

        try {
            $code = app(RequestTenantBackup::class)->handle(null, 'programado');
        } catch (ApiException $exception) {
            return $this->warn($exception->getMessage());
        }

        return "Respaldo {$code} en cola";
    }
}
