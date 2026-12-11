<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Shared\Money\Decimal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PlanPriceLock
{
    public const NOTICE_DAYS = 30;

    public const LIVE = ['trialing', 'active', 'past_due', 'cancel_scheduled', 'suspended'];

    public static function price(object $subscription, object $plan, string $cycle, Carbon $from): ?BigDecimal
    {
        $until = $subscription->price_locked_until ?? null;

        if ($until === null || (string) ($subscription->plan_id ?? '') !== (string) ($plan->id ?? '') || $from->toDateString() > substr((string) $until, 0, 10)) {
            return null;
        }

        $locked = $cycle === 'annual' ? ($subscription->locked_price_year ?? null) : ($subscription->locked_price_month ?? null);

        return $locked === null ? null : Decimal::money($locked);
    }

    public function lock(string $planId, string $planName, string $oldMonth, string $oldYear, string $newMonth, string $newYear): int
    {
        $db = DB::connection('pgsql_platform');
        $today = Carbon::today('America/Lima');
        $until = $today->copy()->addDays(self::NOTICE_DAYS)->toDateString();
        $rows = $db->table('subscriptions')->where('plan_id', $planId)->whereIn('status', self::LIVE)->lockForUpdate()->get(['id', 'tenant_id', 'cycle', 'price_locked_until', 'locked_price_month', 'locked_price_year']);

        foreach ($rows as $row) {
            $active = $row->price_locked_until !== null && substr((string) $row->price_locked_until, 0, 10) >= $today->toDateString();
            $db->table('subscriptions')->where('id', $row->id)->update([
                'price_locked_until' => $until,
                'locked_price_month' => $active && $row->locked_price_month !== null ? $row->locked_price_month : $oldMonth,
                'locked_price_year' => $active && $row->locked_price_year !== null ? $row->locked_price_year : $oldYear,
                'updated_at' => now(),
            ]);

            $annual = $row->cycle === 'annual';
            $kept = $annual ? ($active && $row->locked_price_year !== null ? $row->locked_price_year : $oldYear) : ($active && $row->locked_price_month !== null ? $row->locked_price_month : $oldMonth);
            $next = $annual ? $newYear : $newMonth;
            $unit = $annual ? 'al año' : 'al mes';
            $date = Carbon::parse($until)->format('d/m/Y');
            app(TenantNotice::class)->send((string) $row->tenant_id, "Cambia el precio del plan {$planName}",
                "El precio del plan {$planName} pasa de S/ ".self::money($kept).' a S/ '.self::money($next)." {$unit} (sin IGV). Tu suscripción conserva el precio actual hasta el {$date}: el nuevo precio se aplica desde la primera renovación posterior a esa fecha. Si quieres cambiar de plan o de ciclo, entra en Configuración › Suscripción.");
        }

        return $rows->count();
    }

    private static function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', ',');
    }
}
