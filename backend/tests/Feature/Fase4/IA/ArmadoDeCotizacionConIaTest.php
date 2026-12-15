<?php

use App\Domain\Iam\Models\User;
use App\Domain\Quotes\Actions\QuoteBuilder;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function f4iaPricedPick(): array
{
    return withinTenant(tenantA(), function (): array {
        $user = User::query()->where('code', 'U01')->firstOrFail();
        $builder = app(QuoteBuilder::class);
        $clients = DB::table('crm_clients')->whereNull('deleted_at')->orderBy('code')->limit(6)->pluck('code');
        $date = now('America/Lima')->addDays(20)->toDateString();

        foreach (DB::table('catalog_destinations')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']) as $destination) {
            $product = DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->where('primary_destination_id', $destination->id)->orderBy('code')->value('code');

            if ($product === null) {
                continue;
            }

            foreach ($clients as $client) {
                try {
                    $builder->preview(['client_code' => $client, 'currency' => 'PEN', 'items' => [['product_code' => $product, 'date' => $date, 'qty' => 1, 'pax' => 2, 'segment' => 'Adulto']], 'pax_adt' => 2], $user);

                    return ['client' => (string) $client, 'product' => (string) $product, 'destination' => (string) $destination->name, 'date' => $date];
                } catch (ApiException) {
                }
            }
        }

        throw new RuntimeException('No hay un producto con tarifa vigente para las pruebas.');
    });
}

function f4iaUnpricedProduct(array $pick): string
{
    return (string) withinTenant(tenantA(), function () use ($pick): string {
        $user = User::query()->where('code', 'U01')->firstOrFail();
        $builder = app(QuoteBuilder::class);

        foreach (DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->where('code', '<>', $pick['product'])->orderBy('code')->pluck('code') as $product) {
            try {
                $builder->preview(['client_code' => $pick['client'], 'currency' => 'PEN', 'items' => [['product_code' => $product, 'date' => $pick['date'], 'qty' => 1, 'pax' => 2, 'segment' => 'Adulto']], 'pax_adt' => 2], $user);
            } catch (ApiException) {
                return (string) $product;
            }
        }

        $product = DB::table('catalog_products')->whereNull('deleted_at')->where('status', 'ACTIVE')->where('code', '<>', $pick['product'])->orderBy('code')->first(['id', 'code']);

        if ($product === null) {
            return '';
        }

        DB::table('catalog_rates')->where('product_id', $product->id)->update(['status' => 'inactiva']);

        return (string) $product->code;
    });
}

function f4iaAudited(array $where): bool
{
    return (bool) withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}

function f4iaDraft(string $kind, array $output, ?string $sourceType = null): string
{
    $id = (string) Str::uuid7();
    $user = seedUser('U01');

    withinTenant(tenantA(), fn () => DB::table('sys_ai_requests')->insert([
        'id' => $id,
        'kind' => $kind,
        'source_type' => $sourceType,
        'user_id' => $user->getKey(),
        'prompt' => 'Pedido de prueba',
        'input_ref' => '{}',
        'provider' => 'fake',
        'status' => 'completed',
        'output' => json_encode($output, JSON_UNESCAPED_UNICODE),
        'tokens_in' => 10,
        'tokens_out' => 10,
        'cost_usd' => '0.0001',
        'completed_at' => now(),
        'created_by' => $user->getKey(),
    ]));

    return $id;
}

function f4iaTotals(string $code): array
{
    return withinTenant(tenantA(), function () use ($code): array {
        $version = DB::table('quote_versions as v')->join('quote_quotes as q', 'q.current_version_id', '=', 'v.id')->where('q.code', $code)->first(['v.*']);

        return collect((array) $version)->only(['cost_total', 'sale_total', 'discount_total', 'net_total', 'tax_total', 'grand_total', 'profit_total', 'margin_pct'])->map(fn ($value): string => (string) $value)->all();
    });
}

it('un pedido en lenguaje natural genera una cotización en borrador con servicios reales del catálogo', function () {
    actingAsSeed('U01');
    $pick = f4iaPricedPick();

    $request = $this->postJson('/api/v1/ai/requests', ['kind' => 'itinerary', 'prompt' => "Itinerario de 1 día en {$pick['destination']} para 2 personas"], critical())->assertStatus(202);
    $id = $request->json('data.id');
    expect($request->json('data.can_build_quote'))->toBeTrue()
        ->and($request->json('data.output.days.0.product_code'))->toBe($pick['product']);

    $response = $this->postJson("/api/v1/ai/requests/{$id}/quote", ['client_code' => $pick['client'], 'travel_from' => $pick['date'], 'pax' => 2, 'currency' => 'PEN'])
        ->assertCreated()
        ->assertJsonPath('data.lines', 1)
        ->assertJsonPath('data.request.status', 'applied');

    $code = $response->json('data.quote');
    $quote = rowOf('quote_quotes', $code);
    $items = withinTenant(tenantA(), fn () => DB::table('quote_items as i')->join('catalog_products as p', 'p.id', '=', 'i.product_id')->where('i.quote_version_id', $quote->current_version_id)->get(['p.code', 'i.service_date', 'i.pax', 'i.qty']));

    expect($quote->status)->toBe('borrador')
        ->and($items->pluck('code')->all())->toBe([$pick['product']])
        ->and($response->json('data.request.quote_code'))->toBe($code)
        ->and(f4iaAudited(['entity' => 'Pedido IA', 'entity_id' => $id, 'action' => 'crear_cotizacion']))->toBeTrue();

    $this->postJson("/api/v1/ai/requests/{$id}/quote", ['client_code' => $pick['client'], 'travel_from' => $pick['date'], 'pax' => 2, 'currency' => 'PEN'])
        ->assertStatus(409)->assertJsonPath('code', 'SC-03');
});

it('los montos de la cotización armada por la IA coinciden con el armado manual de los mismos servicios', function () {
    actingAsSeed('U01');
    $pick = f4iaPricedPick();
    $id = f4iaDraft('itinerary', ['title' => 'Viaje de prueba', 'days' => [
        ['day' => 1, 'title' => 'Llegada', 'product_code' => null, 'detail' => 'Traslado.'],
        ['day' => 2, 'title' => 'Tour', 'product_code' => $pick['product'], 'detail' => 'Servicio del catálogo.'],
        ['day' => 3, 'title' => 'Tour', 'product_code' => $pick['product'], 'detail' => 'Continúa.'],
    ], 'pending' => [], 'notes' => '']);
    $start = now('America/Lima')->addDays(19)->toDateString();

    $preview = $this->postJson("/api/v1/ai/requests/{$id}/quote/preview", ['client_code' => $pick['client'], 'travel_from' => $start, 'pax' => 3, 'currency' => 'PEN'])->assertOk();
    expect($preview->json('data.lines'))->toHaveCount(1)
        ->and($preview->json('data.lines.0.date'))->toBe($pick['date'])
        ->and($preview->json('data.pricing.totals.grand_total'))->not->toBeNull();

    $ai = $this->postJson("/api/v1/ai/requests/{$id}/quote", ['client_code' => $pick['client'], 'travel_from' => $start, 'pax' => 3, 'currency' => 'PEN', 'title' => 'Propuesta IA'])->assertCreated()->json('data.quote');

    $manual = $this->postJson('/api/v1/quotes', [
        'client_code' => $pick['client'],
        'title' => 'Propuesta manual',
        'travel_from' => $start,
        'travel_to' => now('America/Lima')->addDays(21)->toDateString(),
        'currency' => 'PEN',
        'pax_adt' => 3,
        'items' => [['product_code' => $pick['product'], 'date' => $pick['date'], 'qty' => 1, 'pax' => 3, 'segment' => 'Adulto']],
    ], critical())->assertCreated()->json('data.code');

    expect(f4iaTotals($ai))->toBe(f4iaTotals($manual))
        ->and(rowOf('quote_quotes', $ai)->travel_to)->toStartWith(now('America/Lima')->addDays(21)->toDateString())
        ->and($preview->json('data.pricing.totals.grand_total'))->toBe(f4iaTotals($ai)['grand_total']);
});

it('los servicios sin tarifa quedan fuera y anotados; si ninguno tiene tarifa no se crea la cotización', function () {
    actingAsSeed('U01');
    $pick = f4iaPricedPick();
    $unpriced = f4iaUnpricedProduct($pick);
    expect($unpriced)->not->toBe('');

    $mixed = f4iaDraft('quote_draft', ['title' => 'Mixta', 'pax' => 2, 'items' => [['product_code' => $pick['product'], 'name' => 'Con tarifa', 'quantity' => 2], ['product_code' => $unpriced, 'name' => 'Sin tarifa', 'quantity' => 2]], 'pending' => [], 'notes' => '']);
    $response = $this->postJson("/api/v1/ai/requests/{$mixed}/quote", ['client_code' => $pick['client'], 'travel_from' => $pick['date'], 'pax' => 2, 'currency' => 'PEN'])->assertCreated();

    expect($response->json('data.lines'))->toBe(1)
        ->and(collect($response->json('data.skipped'))->pluck('product_code')->all())->toBe([$unpriced]);
    $notes = withinTenant(tenantA(), fn () => DB::table('quote_versions as v')->join('quote_quotes as q', 'q.current_version_id', '=', 'v.id')->where('q.code', $response->json('data.quote'))->value('v.notes'));
    expect($notes)->toContain('Sin tarifa para esas fechas');

    $none = f4iaDraft('quote_draft', ['title' => 'Sin nada', 'pax' => 2, 'items' => [['product_code' => $unpriced, 'name' => 'Sin tarifa', 'quantity' => 2]], 'pending' => [], 'notes' => '']);
    $this->postJson("/api/v1/ai/requests/{$none}/quote", ['client_code' => $pick['client'], 'travel_from' => $pick['date'], 'pax' => 2, 'currency' => 'PEN'])
        ->assertStatus(422)->assertJsonPath('code', 'AI-QTE-01');
    expect(rowOf('sys_ai_requests', $none, column: 'id')->status)->toBe('completed');
});

it('un resumen o un borrador ligado a una cotización no se convierte, y la fecha pasada se rechaza', function () {
    actingAsSeed('U01');
    $pick = f4iaPricedPick();
    $summary = f4iaDraft('summary', ['text' => 'Resumen']);

    $this->postJson("/api/v1/ai/requests/{$summary}/quote", ['client_code' => $pick['client'], 'travel_from' => $pick['date'], 'pax' => 2, 'currency' => 'PEN'])
        ->assertStatus(409)->assertJsonPath('code', 'SC-03');

    $itinerary = f4iaDraft('itinerary', ['title' => 'Viaje', 'days' => [['day' => 1, 'title' => 'Tour', 'product_code' => $pick['product'], 'detail' => '']], 'pending' => [], 'notes' => '']);
    $this->postJson("/api/v1/ai/requests/{$itinerary}/quote", ['client_code' => $pick['client'], 'travel_from' => '2020-01-01', 'pax' => 2, 'currency' => 'PEN'])
        ->assertStatus(422)->assertJsonValidationErrors(['travel_from']);
});

it('armar la cotización exige poder cotizar', function () {
    $pick = f4iaPricedPick();
    $id = f4iaDraft('itinerary', ['title' => 'Viaje', 'days' => [['day' => 1, 'title' => 'Tour', 'product_code' => $pick['product'], 'detail' => '']], 'pending' => [], 'notes' => '']);
    actingAsSeed('U05');

    $response = $this->postJson("/api/v1/ai/requests/{$id}/quote", ['client_code' => $pick['client'], 'travel_from' => $pick['date'], 'pax' => 2, 'currency' => 'PEN'])->assertForbidden();
    expect($response->json('required_permissions'))->not->toBeEmpty();
});
