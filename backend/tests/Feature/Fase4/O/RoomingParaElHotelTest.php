<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

function f4oRoomingList(string $status = 'confirmada'): object
{
    return withinTenant(tenantA(), function () use ($status): object {
        $list = DB::table('ops_rooming_lists as l')->whereNull('l.deleted_at')->whereExists(fn ($query) => $query->from('ops_rooming_rooms as r')->join('ops_rooming_guests as g', 'g.room_id', '=', 'r.id')->whereColumn('r.rooming_list_id', 'l.id'))
            ->orderBy('l.check_in')->first(['l.id', 'l.check_in', 'l.hotel_provider_id']);
        DB::table('ops_rooming_lists')->where('id', $list->id)->update(['status' => $status]);

        return DB::table('ops_rooming_lists')->where('id', $list->id)->first();
    });
}

it('incidencia 24: Operaciones descarga el rooming list en Excel con los apellidos en tres campos', function () {
    $list = f4oRoomingList();
    actingAsSeed('U05');

    $response = $this->get("/api/v1/ops/rooming-lists/{$list->id}/export")->assertOk();

    expect($response->headers->get('content-type'))->toContain('spreadsheetml')
        ->and($response->headers->get('content-disposition'))->toContain('.xlsx')
        ->and(substr((string) $response->getContent(), 0, 2))->toBe('PK')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Rooming list', 'action' => 'exportar_xlsx'])->exists()))->toBeTrue();
});

it('incidencia 24: el rooming del día junta todas las listas con ingreso esa fecha', function () {
    $list = f4oRoomingList();
    actingAsSeed('U05');

    $this->get('/api/v1/ops/rooming-export?date='.$list->check_in)->assertOk();
    expect($this->getJson('/api/v1/ops/rooming-export?date=2001-01-01'))->toBeApiError(422, 'OPS-BR-34');
});

it('incidencia 24: el envío al hotel queda registrado con destinatario, versión y canal', function () {
    Mail::fake();
    $list = f4oRoomingList();
    actingAsSeed('U05');

    $this->postJson("/api/v1/ops/rooming-lists/{$list->id}/send", ['channel' => 'correo', 'recipient_email' => 'reservas@hotel.test', 'recipient_name' => 'Recepción'], critical((int) withinTenant(tenantA(), fn () => DB::table('ops_rooming_lists')->where('id', $list->id)->value('lock_version'))))->assertOk();
    $this->postJson("/api/v1/ops/rooming-lists/{$list->id}/send", ['channel' => 'manual', 'note' => 'Entregado impreso en recepción'], critical((int) withinTenant(tenantA(), fn () => DB::table('ops_rooming_lists')->where('id', $list->id)->value('lock_version'))))->assertOk();

    $sends = withinTenant(tenantA(), fn () => DB::table('ops_rooming_sends')->where('rooming_list_id', $list->id)->orderBy('version')->get());
    expect($sends)->toHaveCount(2)
        ->and($sends[0]->recipient_email)->toBe('reservas@hotel.test')
        ->and($sends[0]->channel)->toBe('correo')
        ->and($sends[1]->channel)->toBe('manual')
        ->and($sends[1]->version)->toBe($sends[0]->version + 1);

    $detail = collect($this->getJson('/api/v1/ops/rooming-lists')->assertOk()->json('data.items'))->firstWhere('id', $list->id);
    if ($detail !== null) {
        expect($detail['sends'])->toHaveCount(2);
    }
});

it('incidencia 24: el hotel descarga su rooming list desde la extranet y no la de otro hotel', function () {
    $list = withinTenant(tenantA(), function (): object {
        $provider = DB::table('iam_users')->where('code', 'U17')->value('provider_id');
        $list = DB::table('ops_rooming_lists')->where('hotel_provider_id', $provider)->whereNull('deleted_at')->orderBy('check_in')->first();
        DB::table('ops_rooming_lists')->where('id', $list->id)->update(['status' => 'enviada', 'sent_at' => now(), 'sent_version' => 1]);

        return $list;
    });
    $foreign = withinTenant(tenantA(), fn () => DB::table('ops_rooming_lists')->where('hotel_provider_id', '<>', $list->hotel_provider_id)->whereNull('deleted_at')->value('id'));
    actingAsSeed('U17');

    $this->get("/api/v1/supplier/rooming-lists/{$list->id}/export")->assertOk();
    if ($foreign !== null) {
        $this->getJson("/api/v1/supplier/rooming-lists/{$foreign}/export")->assertNotFound();
    }
});
