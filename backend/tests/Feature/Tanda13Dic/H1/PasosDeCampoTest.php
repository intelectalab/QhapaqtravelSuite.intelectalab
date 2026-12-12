<?php

use Illuminate\Support\Facades\DB;

it('la orden 360 entrega los cinco pasos de campo de cada asignación con su estado y su hora en UTC', function () {
    actingAsSeed('U01');
    $assignment = collect($this->getJson('/api/v1/ops/orders/OP-2026-0413')->assertOk()->json('data.assignments'))->first();
    expect($assignment)->not->toBeNull();

    withinTenant(tenantA(), fn () => DB::table('ops_assignments')->where('id', $assignment['id'])->update([
        'status' => 'en_curso',
        'confirmed_at' => '2026-09-29 08:15:00-05',
        'started_at' => '2026-09-29 09:40:30-05',
        'finished_at' => null,
    ]));
    withinTenant(tenantA(), fn () => DB::table('ops_assignment_checkins')->where('assignment_id', $assignment['id'])->update(['undone_at' => now()]));

    $steps = collect($this->getJson('/api/v1/ops/orders/OP-2026-0413')->assertOk()->json('data.assignments'))->firstWhere('id', $assignment['id'])['steps'];

    expect(array_column($steps, 'key'))->toBe(['confirmado', 'inicio', 'checkin', 'evidencia', 'fin'])
        ->and($steps[0])->toBe(['key' => 'confirmado', 'state' => 'done', 'at' => '2026-09-29T13:15:00Z'])
        ->and($steps[1])->toBe(['key' => 'inicio', 'state' => 'done', 'at' => '2026-09-29T14:40:30Z'])
        ->and($steps[2])->toBe(['key' => 'checkin', 'state' => 'current', 'at' => null])
        ->and($steps[4])->toBe(['key' => 'fin', 'state' => 'todo', 'at' => null]);
});

it('una asignación pendiente no marca ningún paso como actual', function () {
    actingAsSeed('U01');
    $assignment = collect($this->getJson('/api/v1/ops/orders/OP-2026-0413')->assertOk()->json('data.assignments'))->first();

    withinTenant(tenantA(), fn () => DB::table('ops_assignments')->where('id', $assignment['id'])->update(['status' => 'pendiente', 'guide_id' => null, 'driver_id' => null, 'vehicle_id' => null, 'confirmed_at' => null, 'started_at' => null, 'finished_at' => null]));
    withinTenant(tenantA(), fn () => DB::table('ops_assignment_checkins')->where('assignment_id', $assignment['id'])->update(['undone_at' => now()]));

    $steps = collect($this->getJson('/api/v1/ops/orders/OP-2026-0413')->assertOk()->json('data.assignments'))->firstWhere('id', $assignment['id'])['steps'];

    expect(collect($steps)->pluck('state')->all())->not->toContain('current')
        ->and(collect($steps)->whereIn('key', ['confirmado', 'inicio', 'checkin', 'fin'])->pluck('state')->unique()->values()->all())->toBe(['todo']);
});
