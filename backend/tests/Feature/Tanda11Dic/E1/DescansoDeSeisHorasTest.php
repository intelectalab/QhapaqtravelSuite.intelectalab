<?php

use Illuminate\Support\Facades\DB;

beforeEach(fn () => lockSeededBookings());

function e1RestCase(): array
{
    $assignment = withinTenant(tenantA(), fn () => DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')
        ->where('o.code', 'OP-2026-0414')->where('a.service_date', '2026-10-02')->where('a.service_time', '04:30:00')->first(['a.*']));
    $guide = idOf('ops_guides', 'G05');
    withinTenant(tenantA(), function () use ($guide): void {
        $departure = DB::table('catalog_product_departures')->where('status', '<>', 'cancelada')->orderBy('departure_date')->value('id');
        DB::table('catalog_product_departures')->where('id', $departure)->update(['departure_date' => '2026-10-02', 'departure_time' => '07:00', 'guide_id' => $guide]);
    });

    return [$assignment, $guide];
}

it('decisión 13: por defecto el descanso de 6 horas solo avisa y se asigna al confirmar', function () {
    actingAsSeed('U05');
    [$assignment, $guide] = e1RestCase();

    $warned = $this->putJson("/api/v1/ops/assignments/{$assignment->id}/resources", ['guide_id' => $guide], critical((int) $assignment->lock_version));
    expect($warned)->toBeApiError(422, 'OPS-BR-28')
        ->and(json_encode($warned->json(), JSON_UNESCAPED_UNICODE))->toContain('menos de 6 horas');

    $this->putJson("/api/v1/ops/assignments/{$assignment->id}/resources", ['guide_id' => $guide, 'ack_warnings' => true], critical((int) $assignment->lock_version))->assertOk();
    expect((string) rowOf('ops_assignments', $assignment->id, column: 'id')->guide_id)->toBe((string) $guide);
});

it('decisión 13: con «Bloquear» el mismo cruce no se puede confirmar', function () {
    mergeTenantSetting('operations', ['rest_gap_mode' => 'bloquear']);
    actingAsSeed('U05');
    [$assignment, $guide] = e1RestCase();

    expect($this->putJson("/api/v1/ops/assignments/{$assignment->id}/resources", ['guide_id' => $guide, 'ack_warnings' => true], critical((int) $assignment->lock_version)))->toBeApiError(409, 'OPS-BR-21');
});
