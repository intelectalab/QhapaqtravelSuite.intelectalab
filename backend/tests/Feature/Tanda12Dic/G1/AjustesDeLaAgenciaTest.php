<?php

use App\Domain\Finance\Support\PaymentFees;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
});

function g1Patch(string $section, array $changes): TestResponse
{
    $values = test()->getJson('/api/v1/settings')->json("data.sections.{$section}.values") ?? [];
    $version = (int) withinTenant(tenantA(), fn () => DB::table('sys_settings')->where('section', $section)->value('lock_version'));

    return test()->patchJson("/api/v1/settings/{$section}", [...$values, ...$changes], ['If-Match' => (string) $version]);
}

function g1Audited(string $entityId): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración')->where('entity_id', $entityId)->exists());
}

it('los ajustes nuevos de la agencia vuelven con el valor de hoy, se guardan, se auditan y rechazan valores fuera de la lista', function () {
    actingAsSeed('U01');
    $sections = $this->getJson('/api/v1/settings')->assertOk()->json('data.sections');

    expect($sections['operations']['values']['portal_doc_notify'])->toBe('nadie')
        ->and($sections['operations']['values']['portal_doc_replace'])->toBeFalse()
        ->and($sections['catalog']['values']['dynamic_rule_names_b2b'])->toBeTrue();

    g1Patch('operations', ['portal_doc_notify' => 'asesor_operaciones', 'portal_doc_replace' => true])->assertOk();
    g1Patch('currency', ['cancel_note_total_reason' => '06', 'cancel_note_partial_reason' => '07', 'cancel_note_unaccepted' => 'bloquear'])->assertOk();
    g1Patch('catalog', ['dynamic_rule_names_b2b' => false])->assertOk();

    $values = withinTenant(tenantA(), fn () => DB::table('sys_settings')->pluck('values', 'section')->map(fn ($json) => json_decode((string) $json, true)));

    expect($values['operations']['portal_doc_notify'])->toBe('asesor_operaciones')
        ->and($values['operations']['portal_doc_replace'])->toBeTrue()
        ->and($values['currency']['cancel_note_total_reason'])->toBe('06')
        ->and($values['currency']['cancel_note_unaccepted'])->toBe('bloquear')
        ->and($values['catalog']['dynamic_rule_names_b2b'])->toBeFalse()
        ->and(g1Audited('operations.portal_doc_notify'))->toBeTrue()
        ->and(g1Audited('currency.cancel_note_total_reason'))->toBeTrue()
        ->and(g1Audited('catalog.dynamic_rule_names_b2b'))->toBeTrue();

    expect(g1Patch('operations', ['portal_doc_notify' => 'todos'])->status())->toBe(422)
        ->and(g1Patch('currency', ['cancel_note_total_reason' => '09'])->status())->toBe(422)
        ->and(g1Patch('currency', ['cancel_note_unaccepted' => 'nunca'])->status())->toBe(422);
});

it('Ventas no cambia los ajustes de la agencia', function () {
    actingAsSeed('U03');

    expect($this->patchJson('/api/v1/settings/operations', ['portal_doc_notify' => 'asesor']))->toBeApiError(403);
});

it('comisión de la pasarela al devolver: por defecto se pierde; si la agencia elige que se recupera, la rentabilidad resta solo lo no devuelto', function () {
    actingAsSeed('U01');
    $treasury = $this->getJson('/api/v1/treasury/settings')->assertOk()->json('data');
    expect($treasury['refund_fee_mode'])->toBe('se_pierde');

    $setup = withinTenant(tenantA(), function (): array {
        $payment = DB::table('fin_payments')->where('kind', 'cobro')->whereNotNull('reservation_id')->whereIn('status', ['confirmado', 'aplicado'])->where('currency', 'PEN')->orderBy('code')->first(['id', 'reservation_id', 'amount', 'currency', 'code']);
        $account = DB::table('fin_gateway_accounts')->value('id');
        DB::table('fin_payment_fees')->where('payment_id', $payment->id)->delete();
        DB::table('fin_payment_fees')->insert(['id' => (string) Str::uuid7(), 'payment_id' => $payment->id, 'gateway_account_id' => $account, 'currency' => 'PEN', 'status' => 'estimado', 'passed_to_customer' => false, 'gross' => $payment->amount, 'fee' => '40.00', 'fee_tax' => '0.00', 'fx_spread' => '0.00', 'net' => bcsub((string) $payment->amount, '40.00', 2)]);
        DB::table('fin_payments')->where('refund_source_id', $payment->id)->delete();
        DB::table('fin_payments')->insert(['code' => 'PAG-G1-DEV', 'reservation_id' => $payment->reservation_id, 'kind' => 'reembolso', 'source' => 'reserva', 'method' => 'Devolución a la tarjeta', 'amount' => bcdiv((string) $payment->amount, '2', 2), 'currency' => 'PEN', 'fx_rate' => 1, 'paid_on' => now()->toDateString(), 'status' => 'confirmado', 'refund_source_id' => $payment->id]);

        return ['reservation' => (string) $payment->reservation_id];
    });
    $cost = fn () => (string) withinTenant(tenantA(), fn () => app(PaymentFees::class)->costByReservation([$setup['reservation']])->get($setup['reservation']));
    $before = $cost();

    $this->patchJson('/api/v1/treasury/settings', ['refund_fee_mode' => 'se_recupera', 'lock_version' => $treasury['lock_version']])->assertOk();
    $after = $cost();

    expect(bcsub($before, $after, 2))->toBe('20.00')
        ->and(withinTenant(tenantA(), fn () => DB::table('audit_events')->where('entity', 'Configuración de tesorería')->where('after_value', 'like', '%comisión al devolver un cobro: se recupera%')->exists()))->toBeTrue();

    expect($this->patchJson('/api/v1/treasury/settings', ['refund_fee_mode' => 'a_medias']))->toBeApiError(422);
});
