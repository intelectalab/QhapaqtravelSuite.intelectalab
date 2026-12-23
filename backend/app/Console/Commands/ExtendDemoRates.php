<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Shared\Tenancy\TenantContext;
use Database\Support\DemoHorizon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ExtendDemoRates extends Command
{
    protected $signature = 'demo:extender {--simular : Muestra lo que haría y deshace todo al final}';

    protected $description = 'Extiende a 2027 las tarifas, servicios y temporadas de las agencias de demostración';

    public function handle(TenantContext $context): int
    {
        DB::setDefaultConnection('pgsql_owner');
        DB::beginTransaction();

        foreach (Tenant::query()->orderBy('code')->get()->filter(fn (Tenant $tenant): bool => DemoHorizon::applies((string) $tenant->code)) as $tenant) {
            $context->set($tenant);
            $result = (new DemoHorizon($tenant))->extend();
            $this->line("{$tenant->code} {$tenant->commercial_name}: {$result['rates']} tarifas, {$result['services']} servicios, {$result['seasons']} temporadas");
        }

        $context->clear();

        if ($this->option('simular')) {
            DB::rollBack();
            $this->warn('Simulación: no se guardó nada.');

            return self::SUCCESS;
        }

        DB::commit();
        $this->info('Demostración extendida hasta el 31/12/2027.');

        return self::SUCCESS;
    }
}
