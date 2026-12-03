<?php

declare(strict_types=1);

use App\Domain\Platform\Support\Entitlements;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const KINDS = ['módulo' => 'module', 'límite' => 'limit', 'add-on' => 'addon', 'beta' => 'beta'];

    private const ORDER = ['starter', 'professional', 'enterprise'];

    public function up(): void
    {
        $db = $this->db();
        $plans = $db->table('plans')->whereIn('code', self::ORDER)->pluck('id', 'code');

        if ($plans->isEmpty()) {
            return;
        }

        $existing = $db->table('features')->pluck('key')->flip();
        $added = 0;

        foreach (PlanCatalogSeeder::FEATURES as $feature) {
            [$key, $label, $module, $values] = $feature;
            $featureKey = "module.{$key}";

            if ($existing->has($featureKey)) {
                continue;
            }

            $addon = $feature[5] ?? null;
            $db->table('features')->insert([
                'key' => $featureKey,
                'label' => $label,
                'module' => $module,
                'kind' => self::KINDS[$feature[4] ?? 'módulo'],
                'addon_code' => $addon !== null && $db->table('addons')->where('code', $addon)->exists() ? $addon : null,
            ]);

            foreach (self::ORDER as $rank => $code) {
                if ($values[$rank] && $plans->has($code)) {
                    $db->table('plan_features')->insert(['plan_id' => $plans[$code], 'feature_key' => $featureKey, 'value' => $values[$rank] === true ? 'incluido' : (string) $values[$rank]]);
                }
            }

            $added++;
        }

        if ($added > 0) {
            Entitlements::flush();
        }
    }

    public function down(): void {}

    private function db(): Connection
    {
        return DB::connection('pgsql_platform');
    }
};
