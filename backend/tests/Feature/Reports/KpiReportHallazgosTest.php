<?php

use App\Domain\Finance\Support\DebtAging;
use Illuminate\Support\Facades\DB;

it('FIN-BR-06: la antigüedad de la deuda de Reportes usa los 5 tramos unificados', function () {
    actingAsSeed('U01');

    $aging = $this->getJson('/api/v1/reports/kpis')->assertOk()->json('data.collection.aging');

    expect(array_column($aging, 'label'))->toBe(['Por vencer', '1 a 30 días', '31 a 60 días', '61 a 90 días', 'Más de 90 días'])
        ->and(DebtAging::bucket(0))->toBe('Por vencer')
        ->and(DebtAging::bucket(61))->toBe('61 a 90 días')
        ->and(DebtAging::bucket(91))->toBe('Más de 90 días');
});

it('M6: la conversión de leads devuelve su base sin duplicados y cuadra con la tasa', function () {
    actingAsSeed('U01');

    $leads = $this->getJson('/api/v1/reports/kpis')->assertOk()->json('data.leads');
    $duplicates = (int) (collect($leads['by_status'])->firstWhere('status', 'duplicado')['count'] ?? 0);

    expect($leads['valid'])->toBe($leads['total'] - $duplicates)
        ->and($leads['rate'])->toBe($leads['valid'] > 0 ? round($leads['converted'] / $leads['valid'] * 100, 1) : null);
});

it('M6: el panel de ventas cuenta los leads convertidos entre los no duplicados', function () {
    $owner = seedUser('U03')->getKey();
    withinTenant(tenantA(), fn () => DB::table('crm_leads')->where('owner_id', $owner)->whereNull('deleted_at')->orderBy('id')->limit(1)->update(['status' => 'duplicado']));
    $valid = withinTenant(tenantA(), fn () => DB::table('crm_leads')->where('owner_id', $owner)->whereNull('deleted_at')->where('status', '<>', 'duplicado')->count());
    actingAsSeed('U03');

    $conversion = $this->getJson('/api/v1/dashboard/sales')->assertOk()->json('data.kpis.conversion');

    expect($conversion['leads_total'])->toBe($valid)
        ->and($conversion['leads'])->toBe($valid > 0 ? round($conversion['leads_converted'] / $valid * 100, 1) : null);
});
