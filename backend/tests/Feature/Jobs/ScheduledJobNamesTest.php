<?php

use App\Domain\Shared\Jobs\DefaultScheduledJobs;
use App\Domain\Shared\Jobs\JobCatalog;
use Illuminate\Support\Facades\DB;

it('pone al día el nombre de un proceso que ya existía, sin tocar su pausa', function () {
    lockScheduledJobs();

    [$created, $row] = withinTenant(tenantA(), function (): array {
        $jobs = DB::table('sys_scheduled_jobs')->where('tenant_id', tenantA()->getKey())->where('code', 'JOB-01');
        $jobs->update(['name' => 'Expirar holds de disponibilidad', 'paused' => true]);
        $created = app(DefaultScheduledJobs::class)->sync((string) tenantA()->getKey());

        return [$created, $jobs->first(['name', 'paused'])];
    });

    expect($created)->toBe(0)
        ->and($row->name)->toBe(JobCatalog::TENANT['JOB-01']['name'])
        ->and($row->paused)->toBeTrue();
});
