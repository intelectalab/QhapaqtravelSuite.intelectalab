<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalog\Support\ProductPhotos;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PurgeWizardPhotos extends Command
{
    public const HOURS = 24;

    protected $signature = 'catalog:purge-wizard-photos {--tenant= : Código de una sola agencia}';

    protected $description = 'Borra las fotos subidas en el asistente de producto que no se guardaron en 24 horas';

    public function handle(TenantDatabase $database, TenantContext $context, ProductPhotos $photos, AuditLogger $audit): int
    {
        $limit = now()->subHours(self::HOURS);
        $removed = 0;

        $tenants = Tenant::on('pgsql_platform')->when($this->option('tenant'), fn ($query, $code) => $query->where('code', $code))->pluck('id');

        foreach ($tenants as $tenantId) {
            $removed += (int) $database->run((string) $tenantId, function () use ($limit, $photos, $audit): int {
                $rows = DB::table('catalog_product_media as m')->join('catalog_products as p', 'p.id', '=', 'm.product_id')
                    ->whereNotNull('m.wizard_pending_at')->where('m.wizard_pending_at', '<', $limit)
                    ->get(['m.id', 'm.product_id', 'm.storage_path', 'm.file_disk', 'm.file_path', 'm.alt_text', 'm.is_main', 'p.code']);

                foreach ($rows as $row) {
                    DB::table('catalog_destination_contents')->where('hero_media_id', $row->id)->update(['hero_media_id' => null]);
                    $photos->forget($row);
                    DB::table('catalog_product_media')->where('id', $row->id)->delete();

                    if ($row->is_main) {
                        $next = DB::table('catalog_product_media')->where('product_id', $row->product_id)->orderBy('sort_order')->value('id');
                        if ($next !== null) {
                            DB::table('catalog_product_media')->where('id', $next)->update(['is_main' => true]);
                        }
                    }

                    $audit->log('Producto', (string) $row->code, 'modificar', null, "Se borró la foto «{$row->alt_text}»: se subió en el asistente y no se guardó en ".self::HOURS.' horas');
                }

                return $rows->count();
            });
        }

        $context->clear();
        $this->info("Fotos sin guardar borradas: {$removed}.");

        return self::SUCCESS;
    }
}
