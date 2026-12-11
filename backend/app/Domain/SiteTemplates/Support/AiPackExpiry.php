<?php

declare(strict_types=1);

namespace App\Domain\SiteTemplates\Support;

use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class AiPackExpiry
{
    public const MONTHS = 12;

    public const NOTE = 'Vence el paquete';

    public function __construct(private readonly AiCredits $credits, private readonly TenantContext $context) {}

    public function run(?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $limit = $now->copy()->subMonthsNoOverflow(self::MONTHS);
        $packs = $this->credits->packs(false)->keyBy('id');
        $expired = [];

        foreach (array_keys(AiCredits::KINDS) as $kind) {
            DB::transaction(function () use ($kind, $limit, $packs, &$expired): void {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', [$this->context->idOrFail().':ai-credits:'.$kind]);

                foreach ($this->dueLots($kind, $limit, $packs) as $lot) {
                    $credits = min($lot['remaining'], $this->credits->balance($kind));

                    if ($credits <= 0) {
                        continue;
                    }

                    $this->credits->append($kind, 'vencimiento', -$credits, $lot['pack_id'], null, $lot['note']);
                    $expired[$kind] = ($expired[$kind] ?? 0) + $credits;
                }
            });
        }

        return $expired;
    }

    public static function noteFor(stdClass $pack, string $purchasedAt): string
    {
        return mb_substr(self::NOTE.' '.$pack->name.' comprado el '.Carbon::parse($purchasedAt)->utc()->format('Y-m-d H:i:s').' UTC', 0, 200);
    }

    private function dueLots(string $kind, Carbon $limit, Collection $packs): array
    {
        $rows = DB::table('fin_ai_credit_ledger')->where('kind', $kind)->orderBy('occurred_at')->orderBy('id')->get(['id', 'movement', 'credits', 'pack_id', 'note', 'occurred_at']);
        $lots = [];
        $byNote = [];

        foreach ($rows as $row) {
            $credits = (int) $row->credits;

            if ($credits > 0) {
                $pack = $row->pack_id !== null ? $packs->get($row->pack_id) : null;
                $oneTime = $row->movement === 'compra_paquete' && $pack !== null && $pack->billing !== 'mensual';
                $note = $oneTime ? self::noteFor($pack, (string) $row->occurred_at) : null;
                $lots[] = ['remaining' => $credits, 'one_time' => $oneTime, 'pack_id' => $row->pack_id, 'note' => $note, 'at' => Carbon::parse($row->occurred_at), 'expired' => false];

                if ($note !== null) {
                    $byNote[$note] = array_key_last($lots);
                }

                continue;
            }

            $owed = -$credits;

            if ($row->movement === 'vencimiento' && isset($byNote[(string) $row->note])) {
                $index = $byNote[(string) $row->note];
                $lots[$index]['remaining'] = max(0, $lots[$index]['remaining'] - $owed);
                $lots[$index]['expired'] = true;

                continue;
            }

            $monthlyFirst = $row->movement === 'vencimiento' && str_starts_with((string) $row->note, AiCredits::MONTHLY_EXPIRY);

            foreach ($monthlyFirst ? [false, true] : [null] as $pass) {
                foreach ($lots as $index => $lot) {
                    if ($owed <= 0) {
                        break 2;
                    }

                    if ($lot['remaining'] <= 0 || ($pass !== null && $lot['one_time'] !== $pass)) {
                        continue;
                    }

                    $taken = min($lot['remaining'], $owed);
                    $lots[$index]['remaining'] -= $taken;
                    $owed -= $taken;
                }
            }
        }

        return array_values(array_filter($lots, fn (array $lot): bool => $lot['one_time'] && ! $lot['expired'] && $lot['remaining'] > 0 && $lot['at']->lessThanOrEqualTo($limit)));
    }
}
