<?php

declare(strict_types=1);

use App\Domain\Platform\Support\Entitlements;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LABELS = [
        'CRM, leads y ficha del cliente' => 'CRM, consultas y ficha del cliente',
        'Vouchers y rooming list' => 'Vouchers y lista de habitaciones',
    ];

    public function up(): void
    {
        $this->rename(self::LABELS);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::LABELS));
    }

    private function rename(array $labels): void
    {
        $db = DB::connection('pgsql_platform');
        $changed = 0;

        foreach ($labels as $from => $to) {
            $changed += $db->table('features')->where('label', $from)->update(['label' => $to]);
        }

        if ($changed > 0) {
            Entitlements::flush();
        }
    }
};
