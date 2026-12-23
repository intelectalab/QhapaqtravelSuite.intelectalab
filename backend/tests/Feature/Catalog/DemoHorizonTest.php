<?php

use Database\Support\DemoHorizon;
use Illuminate\Support\Facades\DB;

function horizonRun(string $code = 'TNT-0001'): array
{
    return withinTenant(tenantByCode($code), fn () => (new DemoHorizon(tenantByCode($code)))->extend());
}

it('extiende a 2027 las tarifas y servicios sembrados que vencían el 31 de diciembre', function () {
    $before = withinTenant(tenantA(), fn () => DB::table('catalog_rates')->where('valid_to', '2026-12-31')->count());
    $result = horizonRun();

    expect($before)->toBeGreaterThan(0)->and($result['rates'])->toBe($before)->and($result['services'])->toBeGreaterThan(0)
        ->and(withinTenant(tenantA(), fn () => DB::table('catalog_rates')->where('valid_to', '2027-12-31')->count()))->toBe($before);
});

it('no toca una tarifa que la agencia cambió', function () {
    $id = withinTenant(tenantA(), fn () => DB::table('catalog_rates')->where('valid_to', '2026-12-31')->value('id'));
    withinTenant(tenantA(), fn () => DB::table('catalog_rates')->where('id', $id)->update(['valid_to' => '2026-11-15']));
    horizonRun();

    expect(withinTenant(tenantA(), fn () => DB::table('catalog_rates')->where('id', $id)->value('valid_to')))->toBe('2026-11-15');
});

it('crea las temporadas de 2027 una sola vez y no pisa las del cambio de año', function () {
    $first = horizonRun();
    $second = horizonRun();
    $high = withinTenant(tenantA(), fn () => DB::table('catalog_seasons')->where('ref', 'TMP-01-2027')->first());

    expect($first['seasons'])->toBe(6)->and($second)->toBe(['rates' => 0, 'services' => 0, 'seasons' => 0])
        ->and([$high->name, $high->date_from, $high->date_to])->toBe(['Temporada alta 2027 (invierno seco)', '2027-06-01', '2027-08-31']);
});

it('Semana Santa se mueve con la Pascua y no con el calendario', function () {
    horizonRun('TNT-0003');
    $easter = withinTenant(tenantByCode('TNT-0003'), fn () => DB::table('catalog_seasons')->where('name', 'Semana Santa 2027')->first());

    expect([$easter->date_from, $easter->date_to])->toBe(['2027-03-21', '2027-03-28']);
});

it('una agencia dada de baja conserva sus tarifas vencidas', function () {
    expect(horizonRun('TNT-0006'))->toBe(['rates' => 0, 'services' => 0, 'seasons' => 0]);
});
