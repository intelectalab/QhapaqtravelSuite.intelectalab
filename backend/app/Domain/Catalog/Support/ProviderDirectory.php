<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Support;

use App\Domain\Crm\Support\Portfolio;
use App\Domain\Iam\Models\User;
use App\Domain\Operations\Support\OperationsSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ProviderDirectory
{
    public const RESERVATIONS_SHOWN = 60;

    public const PAYABLES_SHOWN = 60;

    private const SETTLED_PAYABLES = ['pagada', 'cancelada'];

    public const TYPES = ['Hotel', 'Transporte', 'Tren', 'Guía', 'Conductor', 'Restaurante', 'Operador', 'Actividad', 'Entrada', 'Otros'];

    public function overview(User $viewer): array
    {
        $today = CatalogAccess::today();
        $contacts = DB::table('catalog_provider_contacts')->orderBy('name')->get(['id', 'provider_id', 'name', 'role', 'phone', 'email'])->groupBy('provider_id');
        $services = DB::table('catalog_services')->whereNull('deleted_at')->orderBy('name')->get(['provider_id', 'ref', 'name', 'type', 'status'])->groupBy('provider_id');
        $products = DB::table('catalog_products')->whereNull('deleted_at')->whereNotNull('main_provider_id')->orderBy('name')->get(['main_provider_id', 'code', 'name', 'status'])->groupBy('main_provider_id');
        $serviceOwners = DB::table('catalog_services')->whereNull('deleted_at')->pluck('provider_id', 'id');
        $components = DB::table('catalog_product_items as i')->join('catalog_products as p', 'p.id', '=', 'i.product_id')->whereNull('p.deleted_at')->orderBy('p.name')
            ->get(['i.provider_id', 'i.service_id', 'p.code', 'p.name', 'p.status'])
            ->flatMap(fn (object $item): array => collect([$item->provider_id, $serviceOwners[$item->service_id] ?? null])->filter()->unique()->map(fn ($owner): array => ['owner' => $owner, 'code' => $item->code, 'name' => $item->name, 'status' => $item->status])->all())
            ->groupBy('owner');

        $providers = DB::table('catalog_providers')->whereNull('deleted_at')->orderBy('name')->get()
            ->map(fn (object $provider) => [
                ...$this->row($provider, $today),
                'contacts' => self::pick($contacts, $provider->id, ['id', 'name', 'role', 'phone', 'email']),
                'services' => self::pick($services, $provider->id, ['ref', 'name', 'type', 'status']),
                'products' => self::involved(self::pick($products, $provider->id, ['code', 'name', 'status']), collect($components[$provider->id] ?? [])),
            ]);

        return [
            'today' => $today,
            'providers' => $providers,
            'options' => $this->options(),
            'can' => $this->can($viewer),
        ];
    }

    public function show(User $viewer, string $ref): array
    {
        $today = CatalogAccess::today();
        $seesCost = CatalogAccess::seesCost($viewer);
        $provider = DB::table('catalog_providers')->where('ref', $ref)->whereNull('deleted_at')->first() ?? throw ApiException::notFound('El proveedor no existe.');
        $services = DB::table('catalog_services')->where('provider_id', $provider->id)->whereNull('deleted_at')->orderBy('name')->get(['id', 'ref', 'name', 'type', 'unit', 'cost', 'currency', 'valid_from', 'valid_to', 'status']);
        $components = DB::table('catalog_product_items as i')->join('catalog_products as p', 'p.id', '=', 'i.product_id')->whereNull('p.deleted_at')
            ->where(fn ($query) => $query->where('i.provider_id', $provider->id)->orWhereIn('i.service_id', $services->pluck('id')))
            ->orderBy('p.name')->get(['p.code', 'p.name', 'p.status']);
        $main = DB::table('catalog_products')->whereNull('deleted_at')->where('main_provider_id', $provider->id)->orderBy('name')->get(['code', 'name', 'status']);
        $products = $main->map(fn (object $product): array => [...(array) $product, 'role' => 'principal'])
            ->concat($components->whereNotIn('code', $main->pluck('code'))->unique('code')->map(fn (object $product): array => [...(array) $product, 'role' => 'componente']))
            ->values();

        return [
            'today' => $today,
            'provider' => [
                ...$this->row($provider, $today),
                'contacts' => DB::table('catalog_provider_contacts')->where('provider_id', $provider->id)->orderBy('name')->get(['id', 'name', 'role', 'phone', 'email']),
                'services' => $services->map(fn (object $service): array => ['ref' => $service->ref, 'name' => $service->name, 'type' => $service->type, 'status' => $service->status])->values(),
                'products' => $products,
            ],
            'services' => $services->map(fn (object $service): array => [
                'ref' => $service->ref,
                'name' => $service->name,
                'type' => $service->type,
                'unit' => $service->unit,
                'cost' => $seesCost ? $service->cost : null,
                'currency' => trim($service->currency),
                'valid_to' => $service->valid_to,
                'state' => ServiceDirectory::serviceState($service, $today),
            ])->values(),
            'products' => $products,
            'reservations' => $viewer->can('reservations.view') ? $this->reservations($viewer, $provider->id, $seesCost) : null,
            'reservation_counts' => $viewer->can('reservations.view') ? $this->reservationCounts($viewer, $provider->id, $today) : null,
            'payables' => $viewer->can('finance.payables') ? $this->payables($provider->id, $today) : null,
            'payable_counts' => $viewer->can('finance.payables') ? $this->payableCounts($provider->id, $today) : null,
            'history' => $viewer->can('catalog.providers.manage') ? CatalogHistory::of('Proveedor', $provider->ref) : null,
            'extranet_users' => $this->can($viewer)['invite'] ? $this->extranetUsers($provider->id) : null,
            'options' => $this->options(),
            'can' => $this->can($viewer),
        ];
    }

    private function extranetUsers(string $providerId): Collection
    {
        return DB::table('iam_users')->where('provider_id', $providerId)->whereNull('deleted_at')->orderBy('name')->get(['code', 'name', 'email', 'status', 'invited_at', 'last_login_at'])
            ->map(fn (object $row): array => [
                'code' => $row->code,
                'name' => $row->name,
                'email' => $row->email,
                'status' => $row->status,
                'invited_at' => $row->invited_at ? Carbon::parse((string) $row->invited_at)->toIso8601String() : null,
                'last_login_at' => $row->last_login_at ? Carbon::parse((string) $row->last_login_at)->toIso8601String() : null,
            ])->values();
    }

    public static function group(Collection $grouped, string $key): array
    {
        $items = $grouped->get($key);

        return $items instanceof Collection ? array_values($items->all()) : [];
    }

    private function reservationServices(User $viewer, string $providerId): Builder
    {
        return Portfolio::scope(DB::table('booking_reservation_services as s')->join('booking_reservations as r', 'r.id', '=', 's.reservation_id')->whereNull('r.deleted_at'), $viewer, 'r.owner_id')
            ->join('crm_clients as c', 'c.id', '=', 'r.client_id')
            ->where('s.provider_id', $providerId);
    }

    private function reservationCounts(User $viewer, string $providerId, string $today): array
    {
        $row = $this->reservationServices($viewer, $providerId)
            ->selectRaw("count(*) as total, count(*) filter (where s.service_date >= ? and s.status <> 'cancelado') as upcoming, count(*) filter (where s.status in ('solicitado', 'pendiente')) as pending, count(*) filter (where s.status in ('confirmado', 'completado')) as confirmed", [$today])
            ->first();

        return ['total' => (int) ($row->total ?? 0), 'upcoming' => (int) ($row->upcoming ?? 0), 'pending' => (int) ($row->pending ?? 0), 'confirmed' => (int) ($row->confirmed ?? 0)];
    }

    private function reservations(User $viewer, string $providerId, bool $seesCost): Collection
    {
        return $this->reservationServices($viewer, $providerId)
            ->orderByDesc('s.service_date')->limit(self::RESERVATIONS_SHOWN)
            ->get(['r.code', 'r.status as reservation_status', 'c.name as client', 's.code as service_code', 's.name', 's.service_date', 's.pax', 's.status', 's.confirmation_code', 's.cost_amount', 's.currency'])
            ->map(fn (object $row): array => [
                'code' => $row->code,
                'client' => $row->client,
                'service_code' => $row->service_code,
                'service' => $row->name,
                'date' => $row->service_date,
                'pax' => (int) $row->pax,
                'status' => $row->status,
                'confirmation_code' => $row->confirmation_code,
                'cost' => $seesCost ? $row->cost_amount : null,
                'currency' => trim((string) $row->currency),
            ]);
    }

    private function payableRows(string $providerId): Builder
    {
        return DB::table('fin_payables as f')->where('f.provider_id', $providerId)->whereNull('f.deleted_at');
    }

    private function payableCounts(string $providerId, string $today): array
    {
        $row = $this->payableRows($providerId)
            ->selectRaw("count(*) as total, count(*) filter (where f.amount > f.paid_amount and f.status not in (?, ?)) as open, count(*) filter (where f.due_date < ? and f.status not in (?, ?)) as overdue, count(*) filter (where f.status = 'pagada') as paid", [...self::SETTLED_PAYABLES, $today, ...self::SETTLED_PAYABLES])
            ->first();

        return ['total' => (int) ($row->total ?? 0), 'open' => (int) ($row->open ?? 0), 'overdue' => (int) ($row->overdue ?? 0), 'paid' => (int) ($row->paid ?? 0)];
    }

    private function payables(string $providerId, string $today): Collection
    {
        return $this->payableRows($providerId)->leftJoin('booking_reservations as r', 'r.id', '=', 'f.reservation_id')
            ->orderByRaw('case when f.status in (?, ?) then 1 else 0 end', self::SETTLED_PAYABLES)->orderBy('f.due_date')->limit(self::PAYABLES_SHOWN)
            ->get(['f.code', 'f.concept', 'f.amount', 'f.paid_amount', 'f.currency', 'f.due_date', 'f.status', 'r.code as reservation'])
            ->map(fn (object $row): array => [
                'code' => $row->code,
                'reservation' => $row->reservation,
                'concept' => $row->concept,
                'due_date' => $row->due_date,
                'overdue' => $row->due_date !== null && $row->due_date < $today && ! in_array($row->status, self::SETTLED_PAYABLES, true),
                'amount' => $row->amount,
                'balance' => number_format(max(0, (float) $row->amount - (float) $row->paid_amount), 2, '.', ''),
                'currency' => trim((string) $row->currency),
                'status' => $row->status,
            ]);
    }

    private function row(object $provider, string $today): array
    {
        return [
            'id' => $provider->id,
            'ref' => $provider->ref,
            'name' => $provider->name,
            'type' => $provider->type,
            'ruc' => trim($provider->ruc),
            'city' => $provider->city,
            'stars' => $provider->stars === null ? null : (int) $provider->stars,
            'contact_name' => $provider->contact_name,
            'phone' => $provider->phone,
            'email' => $provider->email,
            'contract_start' => $provider->contract_start,
            'contract_end' => $provider->contract_end,
            'contract_days' => CatalogAccess::daysUntil($provider->contract_end),
            'currency' => trim($provider->currency),
            'payment_terms' => $provider->payment_terms,
            'status' => $provider->status,
            'state' => ServiceDirectory::providerState($provider, $today),
            'rating' => (float) $provider->rating,
            'rating_note' => $provider->rating_note,
            'response_sla_hours' => $provider->response_sla_hours === null ? null : (int) $provider->response_sla_hours,
        ];
    }

    private function options(): array
    {
        return ['types' => self::TYPES, 'currencies' => CatalogAccess::CURRENCIES, 'agency_response_hours' => app(OperationsSettings::class)->supplierResponseHours()];
    }

    private function can(User $viewer): array
    {
        return ['manage' => $viewer->can('catalog.providers.manage'), 'invite' => $viewer->can('catalog.providers.manage') && $viewer->can('admin.users.manage')];
    }

    private static function pick(Collection $grouped, string $key, array $fields): array
    {
        $rows = [];

        foreach (self::group($grouped, $key) as $item) {
            $rows[] = array_intersect_key((array) $item, array_flip($fields));
        }

        return $rows;
    }

    private static function involved(array $main, Collection $components): array
    {
        $codes = array_column($main, 'code');
        $rows = array_map(fn (array $product): array => [...$product, 'role' => 'principal'], $main);

        foreach ($components->unique('code') as $component) {
            if (! in_array($component['code'], $codes, true)) {
                $rows[] = ['code' => $component['code'], 'name' => $component['name'], 'status' => $component['status'], 'role' => 'componente'];
            }
        }

        return $rows;
    }
}
