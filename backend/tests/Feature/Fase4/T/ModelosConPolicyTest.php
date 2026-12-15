<?php

use App\Domain\Booking\Models\Passenger;
use App\Domain\Booking\Support\PassengerDocument;
use App\Domain\Crm\Models\Client;
use App\Domain\Crm\Models\Lead;
use App\Domain\Finance\Models\Receivable;
use App\Domain\Shared\Data\SensitiveModels;
use App\Domain\Shared\Errors\ApiException;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

function f4tSensitiveTables(): array
{
    $rows = DB::connection('pgsql_owner')->select(
        "select c.relname as table_name from pg_class c join pg_namespace n on n.oid = c.relnamespace join pg_attribute a on a.attrelid = c.oid
         where n.nspname = 'public' and c.relkind in ('r', 'p') and a.attnum > 0 and not a.attisdropped and not c.relispartition
           and (a.attname ~ ? or (a.attname ~ ? and format_type(a.atttypid, a.atttypmod) like 'numeric%'))
         group by c.relname order by c.relname",
        [SensitiveModels::PERSONAL_COLUMNS, SensitiveModels::MONEY_COLUMNS],
    );

    return array_map(fn (object $row): string => (string) $row->table_name, $rows);
}

it('toda tabla con dato personal o con dinero tiene modelo con policy o figura en la lista de pendientes', function () {
    $modeled = array_map(fn (string $model): string => (new $model)->getTable(), array_keys(SensitiveModels::POLICIES));
    $missing = array_values(array_diff(f4tSensitiveTables(), $modeled, SensitiveModels::PENDING));

    expect($missing)->toBe([]);
});

it('la lista de pendientes no incluye tablas que ya tienen modelo ni tablas que ya no existen', function () {
    $modeled = array_map(fn (string $model): string => (new $model)->getTable(), array_keys(SensitiveModels::POLICIES));

    expect(array_values(array_intersect(SensitiveModels::PENDING, $modeled)))->toBe([])
        ->and(array_values(array_diff(SensitiveModels::PENDING, f4tSensitiveTables())))->toBe([]);
});

it('cada modelo sensible apunta a una tabla real y tiene su policy registrada', function (string $model, string $policy) {
    $instance = new $model;

    expect(DB::connection('pgsql_owner')->getSchemaBuilder()->hasTable($instance->getTable()))->toBeTrue()
        ->and(Gate::getPolicyFor($instance))->toBeInstanceOf($policy);
})->with(fn () => collect(SensitiveModels::POLICIES)->map(fn (string $policy, string $model) => [$model, $policy])->values()->all());

it('el modelo del pasajero descifra el documento y lo vuelve a cifrar al guardar', function () {
    withinTenant(tenantA(), function () {
        $passenger = Passenger::query()->whereNotNull('doc_number')->firstOrFail();
        $stored = (string) DB::table('booking_passengers')->where('id', $passenger->getKey())->value('doc_number');

        expect(PassengerDocument::sealed($stored))->toBeTrue()
            ->and($passenger->doc_number)->toBe(PassengerDocument::open($stored));

        $passenger->doc_number = 'X1234567';
        $passenger->save();
        $sealed = (string) DB::table('booking_passengers')->where('id', $passenger->getKey())->value('doc_number');

        expect(PassengerDocument::sealed($sealed))->toBeTrue()
            ->and(PassengerDocument::open($sealed))->toBe('X1234567')
            ->and($passenger->fresh()?->doc_number)->toBe('X1234567');
    });
});

it('el dinero de la cuenta por cobrar sale como Money con su moneda', function () {
    withinTenant(tenantA(), function () {
        $receivable = Receivable::query()->firstOrFail();

        expect($receivable->amount)->toBeInstanceOf(Money::class)
            ->and($receivable->amount->getCurrency()->getCurrencyCode())->toBe(trim((string) $receivable->getRawOriginal('currency')));
    });
});

it('las policies de cliente y lead aplican la cartera del asesor en un solo lugar', function () {
    $advisor = seedUser('U04');
    $manager = seedUser('U01');

    withinTenant(tenantA(), function () use ($advisor, $manager) {
        $other = Lead::query()->whereNotNull('owner_id')->where('owner_id', '<>', $advisor->getKey())->firstOrFail();
        $own = Lead::query()->where('owner_id', $advisor->getKey())->first();
        $foreignClient = Client::query()->where('owner_id', '<>', $advisor->getKey())->whereNotExists(fn ($q) => $q->from('crm_opportunities as o')->whereColumn('o.client_id', 'crm_clients.id')->where('o.owner_id', $advisor->getKey()))
            ->whereNotExists(fn ($q) => $q->from('quote_quotes as q')->whereColumn('q.client_id', 'crm_clients.id')->where('q.owner_id', $advisor->getKey()))
            ->whereNotExists(fn ($q) => $q->from('booking_reservations as r')->whereColumn('r.client_id', 'crm_clients.id')->where('r.owner_id', $advisor->getKey()))->firstOrFail();

        expect(Gate::forUser($manager)->allows('view', $other))->toBeTrue()
            ->and(Gate::forUser($manager)->allows('update', $foreignClient))->toBeTrue();

        if ($own !== null) {
            expect(Gate::forUser($advisor)->allows('update', $own))->toBeTrue();
        }

        expect(fn () => Gate::forUser($advisor)->authorize('view', $other))->toThrow(ApiException::class)
            ->and(fn () => Gate::forUser($advisor)->authorize('update', $foreignClient))->toThrow(ApiException::class);
    });
});
