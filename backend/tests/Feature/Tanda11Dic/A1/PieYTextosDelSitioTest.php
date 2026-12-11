<?php

use Illuminate\Support\Facades\DB;

beforeEach(fn () => lockPlatformBilling());

function a1Draft(): array
{
    return test()->getJson('/api/v1/admin/site-design')->assertOk()->json('data');
}

function a1FooterMethods(): array
{
    return test()->getJson('/api/v1/public/site', siteOf())->assertOk()->json('data.agency.payment_methods');
}

it('de fábrica el pie muestra solo los medios que la agencia acepta de verdad', function () {
    actingAsSeed('U01');
    $draft = a1Draft();

    expect($draft['draft']['footer']['payments'])->toBe(['mode' => 'auto', 'methods' => []])
        ->and(array_column($draft['catalog']['footer_payment_modes'], 'value'))->toBe(['auto', 'manual'])
        ->and(array_column($draft['catalog']['footer_payment_methods'], 'value'))->toBe(['tarjeta', 'transferencia', 'yape', 'plin'])
        ->and(a1FooterMethods())->toContain('tarjeta', 'transferencia', 'yape', 'plin');

    withinTenant(tenantA(), function () {
        DB::table('fin_payment_methods')->where('code', 'like', 'plin%')->update(['active' => false]);
        DB::table('fin_payment_methods')->where('code', 'like', 'yape%')->update(['active' => false]);
        DB::table('fin_gateway_accounts')->whereIn('provider', ['yape', 'plin'])->update(['status' => 'pendiente']);
    });

    expect(a1FooterMethods())->toContain('tarjeta', 'transferencia')->not->toContain('yape')->not->toContain('plin');

    withinTenant(tenantA(), fn () => DB::table('fin_payment_methods')->where('code', 'like', 'yape%')->update(['active' => true]));

    expect(a1FooterMethods())->toContain('yape')->not->toContain('plin');
});

it('la agencia elige a mano los medios del pie, se publica y queda auditado', function () {
    actingAsSeed('U01');
    $data = a1Draft();
    $design = $data['draft'];
    $design['footer']['payments'] = ['mode' => 'manual', 'methods' => ['plin', 'tarjeta']];

    $saved = $this->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $data['lock_version']])->assertOk()->json('data');
    $this->postJson('/api/v1/admin/site-design/publish', ['note' => 'Medios del pie'])->assertOk();

    $audit = withinTenant(tenantA(), fn () => DB::table('audit_events')->where(['entity' => 'Sitio web', 'action' => 'publicar'])->orderByDesc('code')->first());

    expect($saved['pending'])->toContain('Pie de página')
        ->and(a1Draft()['draft']['footer']['payments'])->toBe(['mode' => 'manual', 'methods' => ['tarjeta', 'plin']])
        ->and(a1FooterMethods())->toBe(['tarjeta', 'plin'])
        ->and($audit->after_value)->toBe('Medios del pie');
});

it('rechaza un medio de pago del pie que no existe', function () {
    actingAsSeed('U01');
    $data = a1Draft();
    $design = $data['draft'];
    $design['footer']['payments'] = ['mode' => 'manual', 'methods' => ['bitcoin']];

    $this->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $data['lock_version']])
        ->assertStatus(422)->assertJsonValidationErrors('design.footer.payments.methods.0');

    $design['footer']['payments'] = ['mode' => 'siempre', 'methods' => []];
    $this->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $data['lock_version']])
        ->assertStatus(422)->assertJsonValidationErrors('design.footer.payments.mode');
});

it('los nombres del pie y las razones de por qué elegirnos se editan en Textos por idioma', function () {
    actingAsSeed('U01');
    $data = a1Draft();
    $design = $data['draft'];
    $design['texts'] = [
        'es' => ['footer.exploreLinks.tours' => 'Excursiones', 'footer.helpLinks.account' => 'Mi espacio', 'home.teamTitle' => 'Guías propios en {sedes}', 'home.reviewsText' => 'Nota {calificacion} de 5'],
        'en' => ['footer.helpLinks.claims' => 'Complaints book', 'home.formalText' => 'Licensed · RUC {ruc}'],
    ];

    $saved = $this->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $data['lock_version']])->assertOk()->json('data');

    $after = a1Draft();

    expect($after['draft']['texts']['es']['footer.exploreLinks.tours'])->toBe('Excursiones')
        ->and($after['draft']['texts']['en']['home.formalText'])->toBe('Licensed · RUC {ruc}')
        ->and($saved['pending'])->toContain('Textos');

    $design['texts'] = ['es' => ['footer.exploreLinks.tours' => str_repeat('a', 31)]];
    $this->putJson('/api/v1/admin/site-design/draft', ['design' => $design, 'lock_version' => $after['lock_version']])
        ->assertStatus(422)->assertJsonValidationErrors('design.texts.es.footer.exploreLinks.tours');
});
