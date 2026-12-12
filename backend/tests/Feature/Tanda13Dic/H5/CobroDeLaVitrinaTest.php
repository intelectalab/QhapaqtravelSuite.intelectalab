<?php

use App\Domain\Showcase\Support\ShowcaseBillingPolicy;
use App\Jobs\ShowcaseMonthlyFees;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    lockPlatformBilling();
    lockShowcase();
    h5Platform()->table('platform_settings')->where('key', ShowcaseBillingPolicy::KEY)->delete();
    $now = CarbonImmutable::parse('2026-10-01 04:00:00', 'America/Lima');
    Carbon::setTestNow($now);
    CarbonImmutable::setTestNow($now);
});

function h5Platform(): ConnectionInterface
{
    return DB::connection('pgsql_platform');
}

function h5ShowcaseBooking(object $agency, array $extra = []): string
{
    $listing = h5Platform()->table('platform_showcase_listings')->where('agency_id', $agency->id)->orderBy('code')->first();
    $code = 'SHB-H5'.Str::upper(Str::random(5));
    h5Platform()->table('platform_showcase_bookings')->insert([
        'id' => (string) Str::uuid7(), 'code' => $code, 'listing_id' => $listing->id, 'service_date' => '2026-09-12', 'start_time' => '10:00',
        'traveler_name' => 'Viajero H5', 'traveler_email' => Str::lower($code).'@correo.pe', 'pax' => 2, 'language' => 'es',
        'fee_basis' => 'por_asistente', 'fee_amount' => '118.00', 'cancel_token' => 'tok-'.Str::lower($code), ...$extra,
    ]);

    return $code;
}

function h5AgencyA(): object
{
    return h5Platform()->table('platform_showcase_agencies')->where('tenant_id', tenantA()->getKey())->first();
}

function h5InvoiceOf(string $booking): ?object
{
    return h5Platform()->table('platform_invoices')->where('id', h5Platform()->table('platform_showcase_bookings')->where('code', $booking)->value('invoice_id'))->first();
}

function h5BillMonth(): ShowcaseMonthlyFees
{
    h5Platform()->table('platform_showcase_bookings')->whereNull('invoice_id')->whereNull('fee_waived_at')->where('service_date', '<', '2026-10-01')->where('code', 'not like', 'SHB-H5%')->update(['fee_waived_at' => now()]);
    $job = new ShowcaseMonthlyFees;
    $job->handle();

    return $job;
}

it('la consola muestra los cuatro ajustes del cobro con el comportamiento de hoy, los cambia y audita cada uno', function () {
    actingAsPlatform();
    $this->getJson('/api/v1/platform/showcase/billing-policy')->assertOk()
        ->assertJsonPath('data.unmarked', 'cobrar')
        ->assertJsonPath('data.tax', 'encima')
        ->assertJsonPath('data.card', 'no')
        ->assertJsonPath('data.without_account', 'esperar')
        ->assertJsonPath('data.defaults.tax', 'encima');

    $this->putJson('/api/v1/platform/showcase/billing-policy', ['tax' => 'incluido', 'card' => 'al_emitir'])->assertOk()
        ->assertJsonPath('data.tax', 'incluido')->assertJsonPath('data.card', 'al_emitir')->assertJsonPath('data.unmarked', 'cobrar');

    expect(h5Platform()->table('audit_events')->whereNull('tenant_id')->where('entity', 'Cobro de la vitrina')->whereIn('entity_id', ['IGV de los cargos', 'cobro con tarjeta al emitir'])->count())->toBe(2)
        ->and($this->putJson('/api/v1/platform/showcase/billing-policy', ['tax' => 'incluido']))->toBeApiError(422, 'CFG-BR-01');
    $this->putJson('/api/v1/platform/showcase/billing-policy', ['without_account' => 'regalar'])->assertUnprocessable()->assertJsonValidationErrors(['without_account']);
});

it('por defecto el IGV va encima del cargo; con «incluido» el total de la factura es la suma de los cargos', function () {
    $first = h5ShowcaseBooking(h5AgencyA());
    h5BillMonth();
    $above = h5InvoiceOf($first);

    expect((string) $above->subtotal)->toBe('118.00')
        ->and((string) $above->total)->toBe('139.24');

    h5Platform()->table('platform_settings')->updateOrInsert(['key' => ShowcaseBillingPolicy::KEY], ['value' => json_encode(['tax' => 'incluido']), 'updated_at' => now()]);
    $second = h5ShowcaseBooking(h5AgencyA(), ['service_date' => '2026-09-20']);
    h5BillMonth();
    $included = h5InvoiceOf($second);

    expect((string) $included->total)->toBe('118.00')
        ->and((string) $included->subtotal)->toBe('100.00')
        ->and((string) $included->igv)->toBe('18.00')
        ->and($above->status)->toBe('open');
});

it('con el cobro al emitir, la factura de la vitrina se cobra con la tarjeta de la suscripción', function () {
    h5Platform()->table('platform_settings')->updateOrInsert(['key' => ShowcaseBillingPolicy::KEY], ['value' => json_encode(['card' => 'al_emitir']), 'updated_at' => now()]);
    $booking = h5ShowcaseBooking(h5AgencyA());

    $job = h5BillMonth();
    $invoice = h5InvoiceOf($booking);

    expect($invoice->status)->toBe('paid')
        ->and($job->runResult)->toContain('cobrada con tarjeta')
        ->and(h5Platform()->table('payment_attempts')->where('invoice_id', $invoice->id)->where('source', 'initial')->exists())->toBeTrue();
});

it('agencias sin cuenta: por defecto sus cargos esperan; con «No se cobran» quedan marcados y no vuelven a la cola', function () {
    $agency = h5Platform()->table('platform_showcase_agencies')->whereNull('tenant_id')->orderBy('code')->first();
    $booking = h5ShowcaseBooking($agency);

    $job = h5BillMonth();
    expect($job->runResult)->toContain('sin cuenta en KipuControl')
        ->and(h5Platform()->table('platform_showcase_bookings')->where('code', $booking)->value('fee_waived_at'))->toBeNull();

    h5Platform()->table('platform_settings')->updateOrInsert(['key' => ShowcaseBillingPolicy::KEY], ['value' => json_encode(['without_account' => 'no_cobrar']), 'updated_at' => now()]);
    $job = h5BillMonth();

    expect($job->runResult)->toContain('a la que no se cobró')
        ->and(h5Platform()->table('platform_showcase_bookings')->where('code', $booking)->value('fee_waived_at'))->not->toBeNull()
        ->and(h5Platform()->table('platform_showcase_bookings')->where('code', $booking)->value('invoice_id'))->toBeNull()
        ->and(h5Platform()->table('audit_events')->where(['entity' => 'Vitrina cargos', 'entity_id' => $agency->code, 'action' => 'no_cobrar'])->exists())->toBeTrue();

    expect(h5BillMonth()->runResult)->not->toContain('a la que no se cobró');
});
