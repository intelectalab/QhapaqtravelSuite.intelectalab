<?php

use App\Domain\Booking\Support\ScheduleConflicts;
use Illuminate\Support\Facades\DB;

function f4oOverlappingReservation(): object
{
    return withinTenant(tenantA(), function (): object {
        $reservation = DB::table('booking_reservations as r')->whereNull('r.deleted_at')->whereNotIn('r.status', ['cancelada', 'borrador'])
            ->whereRaw("(select count(*) from booking_reservation_services s where s.reservation_id = r.id and s.service_kind <> 'alojamiento' and s.status not in ('cancelado', 'rechazado') and s.replaced_by_id is null) >= 2")
            ->orderBy('r.code')->first(['r.id', 'r.code']);
        $services = DB::table('booking_reservation_services')->where('reservation_id', $reservation->id)->where('service_kind', '<>', 'alojamiento')->whereNotIn('status', ['cancelado', 'rechazado'])->whereNull('replaced_by_id')->orderBy('code')->get(['id', 'service_date']);
        DB::table('booking_reservation_services')->where('reservation_id', $reservation->id)->update(['service_time' => null]);
        DB::table('booking_reservation_services')->where('id', $services[0]->id)->update(['service_time' => '09:00', 'service_kind' => 'tour']);
        DB::table('booking_reservation_services')->where('id', $services[1]->id)->update(['service_time' => '09:30', 'service_kind' => 'tour', 'service_date' => $services[0]->service_date]);
        DB::table('booking_reservations')->where('id', $reservation->id)->update(['arrival_time' => null, 'departure_time' => null, 'schedule_ack' => '[]']);

        return $reservation;
    });
}

it('incidencia 25: dos servicios que se pisan el mismo día generan un aviso que se puede dar por revisado', function () {
    $reservation = f4oOverlappingReservation();
    actingAsSeed('U01');

    $state = $this->getJson("/api/v1/reservations/{$reservation->code}/schedule")->assertOk()->json('data');
    $cruce = collect($state['schedule']['items'] ?? $state['items'] ?? [])->firstWhere('type', 'cruce');
    expect($cruce)->not->toBeNull()->and($cruce['text'])->toContain('09:30');

    $after = $this->postJson("/api/v1/reservations/{$reservation->code}/schedule/ack", ['keys' => [$cruce['key']]])->assertOk()->json('data');
    $items = collect($after['schedule']['items'] ?? $after['items'] ?? []);
    expect($items->firstWhere('key', $cruce['key'])['acknowledged'])->toBeTrue()
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Reserva', 'action' => 'revisar_cruces'])->exists()))->toBeTrue();
});

it('incidencia 25: la hora del vuelo de llegada se guarda y avisa del tour que empieza antes', function () {
    $reservation = f4oOverlappingReservation();
    actingAsSeed('U01');

    $state = $this->putJson("/api/v1/reservations/{$reservation->code}/flight-times", ['arrival_time' => '11:00', 'departure_time' => null])->assertOk()->json('data');

    expect($state['arrival_time'])->toBe('11:00')
        ->and(collect($state['schedule']['items'] ?? $state['items'] ?? [])->pluck('type'))->toContain('antes_de_llegada');
    $this->putJson("/api/v1/reservations/{$reservation->code}/flight-times", ['arrival_time' => '25:00'])->assertStatus(422);
});

it('incidencia 25: el aviso respeta la duración del servicio y se apaga desde Configuración', function () {
    $conflicts = app(ScheduleConflicts::class);
    $entries = [
        ['key' => 'A', 'label' => 'City tour', 'date' => '2026-12-20', 'time' => '09:00', 'kind' => 'tour', 'minutes' => 240],
        ['key' => 'B', 'label' => 'Almuerzo', 'date' => '2026-12-20', 'time' => '12:00', 'kind' => 'otro'],
        ['key' => 'C', 'label' => 'Hotel', 'date' => '2026-12-20', 'time' => '10:00', 'kind' => 'alojamiento'],
    ];

    $warnings = withinTenant(tenantA(), fn () => $conflicts->check($entries));
    expect($warnings)->toHaveCount(1)->and($warnings[0]['first'])->toBe('City tour')->and($warnings[0]['second'])->toBe('Almuerzo');

    actingAsSeed('U01');
    $this->patchJson('/api/v1/settings/operations', [...$this->getJson('/api/v1/settings')->json('data.sections.operations.values'), 'schedule_warnings' => false], ['If-Match' => (string) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', 'operations')->value('lock_version'))])->assertOk();
    expect(withinTenant(tenantA(), fn () => app(ScheduleConflicts::class)->check($entries)))->toBe([]);
});
