<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function f4oGuide(string $code = 'U09'): object
{
    return withinTenant(tenantA(), fn () => DB::table('ops_guides')->where('id', DB::table('iam_users')->where('code', $code)->value('guide_id'))->first());
}

it('incidencia 23: la agencia mantiene su lista de especialidades de guía con alta, edición y baja', function () {
    actingAsSeed('U05');

    $created = $this->postJson('/api/v1/ops/guide-specialties', ['name' => 'Alta montaña', 'description' => 'Rutas sobre 4 500 m con aclimatación'])->assertCreated()->json('data');
    $this->postJson('/api/v1/ops/guide-specialties', ['name' => 'alta montaña'])->assertStatus(422);
    $this->patchJson("/api/v1/ops/guide-specialties/{$created['id']}", ['name' => 'Alta montaña y nevados'])->assertOk()->assertJsonPath('data.id', $created['id']);

    $list = $this->getJson('/api/v1/ops/guide-specialties')->assertOk()->json('data');
    expect(collect($list)->pluck('name'))->toContain('Alta montaña y nevados')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Especialidad de guía'])->exists()))->toBeTrue();

    $this->deleteJson("/api/v1/ops/guide-specialties/{$created['id']}")->assertOk();
    expect(collect($this->getJson('/api/v1/ops/guide-specialties')->json('data'))->pluck('id'))->not->toContain($created['id']);
});

it('incidencia 23: el guía guarda sus especialidades y la asignación avisa cuando no tiene la del servicio', function () {
    actingAsSeed('U05');
    $birding = $this->postJson('/api/v1/ops/guide-specialties', ['name' => 'Observación de aves'])->assertCreated()->json('data.id');
    $guide = f4oGuide();

    $this->patchJson("/api/v1/ops/resources/guide/{$guide->id}", [
        'full_name' => $guide->full_name, 'languages' => ['ES'], 'license_number' => $guide->license_number ?? 'LIC-0001', 'status' => 'disponible', 'specialties' => [$birding],
    ])->assertOk();
    expect(withinTenant(tenantA(), fn () => DB::table('ops_guides')->where('id', $guide->id)->value('specialties')))->toContain($birding);

    $this->patchJson("/api/v1/ops/resources/guide/{$guide->id}", [
        'full_name' => $guide->full_name, 'languages' => ['ES'], 'license_number' => $guide->license_number ?? 'LIC-0001', 'status' => 'disponible', 'specialties' => [(string) Str::uuid7()],
    ])->assertStatus(422);

    $assignment = withinTenant(tenantA(), function () use ($birding): object {
        $row = DB::table('ops_assignments as a')->join('ops_orders as o', 'o.id', '=', 'a.order_id')->join('booking_reservation_services as s', 's.id', '=', 'a.reservation_service_id')
            ->whereNull('a.shared_departure_id')->whereNotNull('s.catalog_service_id')->whereNotIn('o.status', ['completada', 'cancelada'])->orderBy('o.code')->first(['a.id', 's.catalog_service_id']);
        if ($row !== null) {
            DB::table('catalog_services')->where('id', $row->catalog_service_id)->update(['guide_specialties' => '{'.$birding.'}']);
        }

        return $row ?? (object) ['id' => null];
    });

    if ($assignment->id === null) {
        $this->markTestSkipped('La semilla no tiene servicios de catálogo enlazados a una asignación.');
    }

    $other = f4oGuide('U10');
    $preview = $this->postJson("/api/v1/ops/assignments/{$assignment->id}/validate", ['guide_id' => $other->id])->assertOk()->json('data');

    expect($preview['context']['specialties'])->toContain('Observación de aves')
        ->and(collect($preview['warnings'])->implode(' '))->toContain('no tiene la especialidad del servicio')
        ->and(collect($preview['candidates'])->firstWhere('value', $guide->id)['missing_specialties'])->toBe([])
        ->and(collect($preview['candidates'])->firstWhere('value', $other->id)['missing_specialties'])->toBe(['Observación de aves']);
});

it('incidencia 23: la especialidad que se da de baja sale de los guías que la tenían', function () {
    actingAsSeed('U05');
    $id = $this->postJson('/api/v1/ops/guide-specialties', ['name' => 'Arqueología inca'])->assertCreated()->json('data.id');
    $guide = f4oGuide();
    withinTenant(tenantA(), fn () => DB::table('ops_guides')->where('id', $guide->id)->update(['specialties' => '{'.$id.'}']));

    $this->deleteJson("/api/v1/ops/guide-specialties/{$id}")->assertOk();

    expect(withinTenant(tenantA(), fn () => DB::table('ops_guides')->where('id', $guide->id)->value('specialties')))->toBe('{}');
});

it('incidencia 23: ventas no administra especialidades de guía', function () {
    actingAsSeed('U03');

    expect($this->postJson('/api/v1/ops/guide-specialties', ['name' => 'Gastronomía']))->toBeApiError(403);
});
