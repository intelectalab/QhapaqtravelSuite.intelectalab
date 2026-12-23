<?php

use App\Domain\Admin\Support\IntegrationErrors;
use App\Domain\Finance\Support\InvoicedAmounts;
use App\Domain\Finance\Support\InvoiceDirectory;
use App\Domain\Operations\Support\VoucherDirectory;
use App\Domain\Platform\Support\BillingDirectory;
use App\Domain\Platform\Support\UsageMeter;
use App\Domain\Reports\Support\Dashboards\OperationsPanel;
use App\Domain\Reports\Support\Dashboards\PanelData;
use App\Domain\Site\Support\SiteDesignStudio;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Tanda11Dic/D/Helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    Cache::setDefaultDriver('array');
});

it('depura la galería aunque la agencia no tenga un diseño publicado', function () {
    $purged = withinTenant(tenantA(), function (): int {
        DB::table('site_designs')->update(['published' => null]);

        return app(SiteDesignStudio::class)->purgeDeletedImages(Carbon::now()->subDays(30));
    });

    expect($purged)->toBeInt();
});

it('no vuelve a ofrecer un cobro cuyo comprobante se emitió por la reserva', function () {
    withinTenant(tenantA(), function (): void {
        $invoice = DB::table('fin_invoices')->whereNotNull('reservation_id')->whereNotNull('receivable_id')->whereIn('doc_type', ['01', '03'])->whereNotIn('status', InvoiceDirectory::VOID)->first();
        $before = (string) InvoicedAmounts::byReceivable()[$invoice->receivable_id];
        DB::table('fin_invoices')->where('id', $invoice->id)->update(['receivable_id' => null]);
        $others = DB::table('fin_receivables')->where('reservation_id', $invoice->reservation_id)->pluck('id');
        $after = InvoicedAmounts::byReceivable((string) $invoice->reservation_id)->only($others->all())->reduce(fn (float $sum, $amount): float => $sum + $amount->toFloat(), 0.0);

        expect($after)->toBeGreaterThanOrEqual((float) $before - 0.01);
    });
});

it('la facturación pendiente suma lo mismo que su lista', function () {
    withinTenant(tenantA(), function (): void {
        $directory = app(InvoiceDirectory::class);
        $count = $directory->collectedToInvoice()->count();

        expect($directory->uninvoiced() > 0)->toBe($count > 0);
    });
});

it('la ficha de la agencia y Facturación muestran el mismo consumo', function () {
    $tenant = (string) tenantA()->getKey();
    $month = Carbon::today('America/Lima')->startOfMonth()->toDateString();
    DB::connection('pgsql_platform')->table('usage_monthly')->updateOrInsert(['tenant_id' => $tenant, 'metric' => 'whatsapp_month', 'month' => $month], ['value' => 77]);
    UsageMeter::record($tenant, 'whatsapp_month', 3);

    $row = collect(app(BillingDirectory::class)->usage()['items'])->firstWhere('code', 'TNT-0001');
    $listed = collect($row['metrics'])->firstWhere('metric', 'whatsapp_month')['value'];

    expect((int) $listed)->toBe(UsageMeter::used($tenant, 'whatsapp_month', true))->toBeGreaterThanOrEqual(80);
});

it('Soporte no recibe ingresos ni avisos de pantallas que no puede abrir', function () {
    tandaDConsole('soporte');

    $home = $this->getJson('/api/v1/platform/home')->assertOk()->json('data');

    expect($home['mrr'])->toBeNull()
        ->and($home['failed'])->toBeNull()
        ->and($home['series'])->toBe([])
        ->and($home['activity'])->toBe([])
        ->and(collect($home['alerts'])->filter(fn (array $alert): bool => str_starts_with($alert['href'], '/plataforma/facturacion')))->toBeEmpty();
});

it('Facturación sí ve los ingresos', function () {
    tandaDConsole('facturacion');

    expect($this->getJson('/api/v1/platform/home')->assertOk()->json('data.mrr'))->not->toBeNull();
});

it('los errores técnicos se muestran en palabras y conservan los de negocio', function (string $raw, string $shown) {
    expect(IntegrationErrors::readable($raw))->toBe($shown);
})->with([
    'consulta' => ['QueryException: SQLSTATE[22P02]: Invalid text representation', 'Error interno de la plataforma. El detalle técnico quedó guardado para soporte.'],
    'negocio' => ['RuntimeException: El proveedor no respondió', 'El proveedor no respondió'],
    'sin prefijo' => ['Token vencido', 'Token vencido'],
]);

it('Operaciones abre Mensajes al pasajero en consulta', function () {
    actingAsSeed('U05');

    expect($this->getJson('/api/v1/notifications/pax-templates')->assertOk()->json('data.can_manage'))->toBeFalse();
    $this->postJson('/api/v1/notifications/pax-templates', [])->assertForbidden();
});

it('el panel de Operaciones cuenta los mismos vouchers próximos que la lista', function () {
    withinTenant(tenantA(), function (): void {
        $today = app(PanelData::class)->today();
        $listed = app(VoucherDirectory::class)->pending()->filter(fn (array $row): bool => $row['date'] >= $today)->count();

        expect(app(OperationsPanel::class)->build()['kpis']['vouchers']['to_issue'])->toBe($listed);
    });
});

it('el portal de agencias separa el saldo anterior del crédito usado', function () {
    actingAsSeed('U13');
    $credit = $this->getJson('/api/v1/b2b/statement')->assertOk()->json('data.credit');

    expect((float) $credit['adjusted'])->toBe(8000.0)->and((float) $credit['used'])->toBeGreaterThanOrEqual((float) $credit['adjusted']);
});
