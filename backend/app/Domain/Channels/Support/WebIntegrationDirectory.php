<?php

declare(strict_types=1);

namespace App\Domain\Channels\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class WebIntegrationDirectory
{
    public const METHODS = ['webcomponent' => 'Web component', 'iframe' => 'Iframe', 'script' => 'Script con botón', 'link' => 'Enlace directo'];

    public const WEBHOOK_EVENTS = [
        'reservation.confirmed' => 'Reserva confirmada, también las que llegan del sitio y del widget',
        'reservation.cancelled' => 'Reserva cancelada',
        'payment.applied' => 'Pago de adelanto o de saldo aplicado',
        'voucher.issued' => 'Voucher emitido para un servicio de la reserva',
        'lead.created' => 'Consulta nueva desde el sitio, el widget o cualquier otra vía, con su origen y campaña',
    ];

    private function webhooks(): array
    {
        $hooks = DB::table('integration_webhooks')->where('status', 'active')->get(['url', 'events']);

        return collect(self::WEBHOOK_EVENTS)->map(function (string $when, string $event) use ($hooks): array {
            $subscribed = $hooks->filter(fn (object $hook): bool => in_array($event, array_filter(explode(',', trim((string) $hook->events, '{}'))), true));

            return ['event' => $event, 'when' => $when, 'subscriptions' => $subscribed->count(), 'endpoints' => $subscribed->pluck('url')->values()->all()];
        })->values()->all();
    }

    public function domains(): Collection
    {
        return DB::table('channel_widget_domains as d')->leftJoin('iam_users as u', 'u.id', '=', 'd.created_by')->orderBy('d.created_at')
            ->get(['d.id', 'd.domain', 'd.cms', 'd.status', 'd.verify_token', 'd.verified_at', 'd.verify_method', 'd.plugin_version', 'd.plugin_seen_at', 'd.created_at', 'd.updated_at', 'u.name as added_by'])
            ->map(fn (object $row): array => [
                'id' => $row->id,
                'domain' => $row->domain,
                'cms' => $row->cms,
                'status' => $row->status,
                'token' => $row->verify_token,
                'verified_at' => $row->verified_at,
                'verify_method' => $row->verify_method,
                'plugin_version' => $row->plugin_version,
                'plugin_seen_at' => $row->plugin_seen_at,
                'checking_until' => $row->status === 'pendiente' ? WidgetDomainVerifier::checkingUntil($row->updated_at)?->toIso8601String() : null,
                'added_at' => $row->created_at,
                'added_by' => $row->added_by,
            ])->values();
    }

    public function defaults(): array
    {
        $stored = DB::table('channel_widget_config')->value('defaults');
        $defaults = $stored !== null ? (json_decode((string) $stored, true) ?: []) : [];
        $product = isset($defaults['product']) ? DB::table('catalog_products')->where('ref', $defaults['product'])->orWhere('code', $defaults['product'])->first(['code', 'name']) : null;

        return [
            'product' => $product?->code,
            'product_name' => $product?->name,
            'mode' => $defaults['mode'] ?? 'producto',
            'category' => $defaults['category'] ?? null,
            'lang' => $defaults['lang'] ?? 'es',
            'currency' => $defaults['currency'] ?? 'PEN',
            'theme' => $defaults['theme'] ?? '#0A3A73',
            'radius' => (int) ($defaults['radius'] ?? 10),
            'reviews' => (bool) ($defaults['reviews'] ?? false),
            'method' => $defaults['method'] ?? 'webcomponent',
            'domain' => $defaults['domain'] ?? null,
        ];
    }

    public function publishedProducts(): Collection
    {
        return DB::table('catalog_products as p')
            ->join('catalog_product_channels as c', fn ($join) => $join->on('c.product_id', '=', 'p.id')->where('c.channel', 'ecommerce')->where('c.is_published', true))
            ->whereNull('p.deleted_at')->orderBy('p.name')->get(['p.code', 'p.name']);
    }

    public function categories(): Collection
    {
        return DB::table('catalog_products as p')
            ->join('catalog_product_channels as c', fn ($join) => $join->on('c.product_id', '=', 'p.id')->where('c.channel', 'ecommerce')->where('c.is_published', true))
            ->join('catalog_product_categories as k', 'k.id', '=', 'p.category_id')
            ->whereNull('p.deleted_at')->distinct()->orderBy('k.name')->pluck('k.name')->values();
    }

    public function overview(User $viewer): array
    {
        $config = DB::table('channel_widget_config as w')->leftJoin('iam_users as u', 'u.id', '=', 'w.created_by')->first(['w.*', 'u.name as created_by_name']);
        $subdomain = (string) app(TenantContext::class)->tenant()->subdomain;
        $domains = $this->domains();
        $events = DB::table('channel_web_events as e')->leftJoin('crm_clients as c', 'c.id', '=', 'e.client_id')->orderByDesc('e.occurred_at')->limit(50)->get(['e.id', 'e.occurred_at', 'e.session_id', 'e.event', 'e.params', 'e.locale', 'e.currency', 'c.name as client']);

        return [
            'config' => $config ? [
                'tenant_slug' => $config->tenant_slug,
                'public_key' => $config->public_key,
                'key_created_at' => $config->created_at,
                'key_created_by' => $config->created_by_name,
                'cdn' => WidgetHosts::cdn(),
                'host' => WidgetHosts::host($subdomain),
                'site' => WidgetHosts::site($subdomain),
                'key_rotated_at' => $config->updated_at,
                'previous_key_until' => $config->prev_expires_at !== null && strtotime((string) $config->prev_expires_at) > time() ? $config->prev_expires_at : null,
            ] : null,
            'defaults' => $this->defaults(),
            'domains' => $domains,
            'events' => $events->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'at' => $row->occurred_at,
                'session' => $row->session_id,
                'event' => $row->event,
                'params' => json_decode((string) $row->params, true) ?: (object) [],
                'locale' => $row->locale,
                'currency' => $row->currency,
                'client' => $row->client,
            ])->values(),
            'kpis' => [
                'domains' => $domains->count(),
                'verified' => $domains->where('status', 'verificado')->count(),
                'events' => DB::table('channel_web_events')->count(),
                'sessions' => DB::table('channel_web_events')->distinct()->count('session_id'),
                'handoffs' => DB::table('channel_widget_handoffs')->count(),
            ],
            'products' => $this->publishedProducts(),
            'webhooks' => $this->webhooks(),
            'handoffs' => DB::table('channel_widget_handoffs as h')->leftJoin('catalog_products as p', 'p.id', '=', 'h.product_id')->orderByDesc('h.created_at')->limit(10)
                ->get(['h.code', 'h.created_at', 'h.service_date', 'h.pax', 'h.quote_snapshot', 'h.currency_display', 'h.origin_domain', 'h.status', 'p.name as product'])
                ->map(function (object $row): array {
                    $pax = json_decode((string) $row->pax, true) ?: [];
                    $quote = json_decode((string) $row->quote_snapshot, true) ?: [];

                    return [
                        'code' => $row->code,
                        'at' => $row->created_at,
                        'product' => $row->product,
                        'date' => $row->service_date,
                        'pax' => array_sum(array_map('intval', array_intersect_key($pax, array_flip(['adults', 'children', 'infants', 'adt', 'chd', 'inf'])))),
                        'total' => isset($quote['total']) ? (string) $quote['total'] : null,
                        'currency' => $quote['currency'] ?? $row->currency_display,
                        'origin' => $row->origin_domain,
                        'status' => $row->status,
                    ];
                })->values(),
            'categories' => $this->categories(),
            'wordpress' => app(WordPressPlugin::class)->overview($config),
            'methods' => collect(self::METHODS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            'can_manage' => $viewer->can('channels.ecommerce.manage'),
            'can_rotate' => $viewer->can('admin.api.manage'),
        ];
    }
}
