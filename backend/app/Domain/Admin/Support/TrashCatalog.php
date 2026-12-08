<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Shared\Errors\ApiException;

final class TrashCatalog
{
    public const PERMISSION = 'admin.backups.manage';

    private const PRODUCT = '(select p.code from catalog_products p where p.id = t.product_id)';

    public static function entries(): array
    {
        $entries = [
            new TrashEntry('catalog_products', 'Productos', ['code', 'name'], 'catalog.products.activate', parents: ['category_id' => 'catalog_product_categories'], versioned: true),
            new TrashEntry('catalog_product_categories', 'Categorías', ['ref', 'name'], 'catalog.products.update'),
            new TrashEntry('catalog_product_subcategories', 'Subcategorías', ['name', '(select c.name from catalog_product_categories c where c.id = t.category_id)'], 'catalog.products.update', parents: ['category_id' => 'catalog_product_categories']),
            new TrashEntry('catalog_product_types', 'Tipos de producto', ['name'], 'catalog.products.update'),
            new TrashEntry('catalog_destinations', 'Destinos', ['ref', 'name'], 'catalog.products.update', parents: ['parent_id' => 'catalog_destinations']),
            new TrashEntry('catalog_product_addons', 'Complementos del producto', ['code', 'name', self::PRODUCT], 'catalog.products.manage_rates', parents: ['product_id' => 'catalog_products']),
            new TrashEntry('catalog_product_b2b_rates', 'Tarifas B2B', [self::PRODUCT, '(select a.legal_name from channel_b2b_agencies a where a.id = t.agency_id)'], 'catalog.products.update', [['product_id', 'agency_id']], ['product_id' => 'catalog_products', 'agency_id' => 'channel_b2b_agencies']),
            new TrashEntry('catalog_product_promotions', 'Promociones', ['ref', 'name', self::PRODUCT], 'catalog.products.update', [['promo_code']], ['product_id' => 'catalog_products']),
            new TrashEntry('catalog_seasons', 'Temporadas', ['ref', 'name'], 'catalog.products.manage_rates'),
            new TrashEntry('catalog_allotments', 'Cupos', ['code', 'name'], 'catalog.allotments.manage', parents: ['provider_id' => 'catalog_providers', 'service_id' => 'catalog_services'], versioned: true),
            new TrashEntry('catalog_availability_ranges', 'Rangos de disponibilidad', ['code', self::PRODUCT], 'catalog.allotments.manage', parents: ['product_id' => 'catalog_products']),
            new TrashEntry('crm_clients', 'Clientes', ['code', 'name'], 'crm.clients.manage', [['doc_type', 'doc_number']]),
            new TrashEntry('quote_quotes', 'Cotizaciones', ['code', 'title'], 'quotes.create', parents: ['client_id' => 'crm_clients'], versioned: true),
            new TrashEntry('ops_order_tasks', 'Tareas de órdenes', ['(select o.code from ops_orders o where o.id = t.order_id)', 'title'], 'operations.assign', parents: ['order_id' => 'ops_orders']),
            new TrashEntry('ops_guides', 'Guías', ['code', 'full_name'], 'operations.assign'),
            new TrashEntry('ops_drivers', 'Conductores', ['code', 'full_name'], 'operations.assign'),
            new TrashEntry('ops_vehicles', 'Vehículos', ['plate', 'vehicle_type'], 'operations.assign'),
            new TrashEntry('cms_contents', 'Contenidos del sitio', ['code', 'title'], 'channels.cms.publish', [['slug']], versioned: true),
            new TrashEntry('mkt_segments', 'Segmentos', ['code', 'name'], 'marketing.campaigns.manage', versioned: true),
            new TrashEntry('collab_approval_rules', 'Reglas de aprobación', ['code', 'request_type'], 'admin.settings.manage', [['request_type', 'level', 'min_amount_pen']]),
            new TrashEntry('integration_webhooks', 'Webhooks', ['code', 'url'], 'admin.api.manage'),
            new TrashEntry('iam_sedes', 'Sedes', ['code', 'name'], 'admin.users.manage'),
        ];

        return array_combine(array_map(fn (TrashEntry $entry): string => $entry->table, $entries), $entries);
    }

    public static function find(string $table): TrashEntry
    {
        return self::entries()[$table] ?? throw new ApiException(404, 'RESOURCE_NOT_FOUND', 'TRASH_UNKNOWN_TABLE', 'Esa tabla no tiene papelera.');
    }
}
