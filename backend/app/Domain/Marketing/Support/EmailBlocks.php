<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EmailBlocks
{
    public const REASONS = ['rebote' => 'Rebote definitivo', 'rebotes_temporales' => 'Rebotes temporales seguidos', 'queja' => 'Marcado como correo no deseado'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function blocked(): array
    {
        return DB::table('mkt_email_blocks')->whereNotNull('blocked_at')->pluck('address')->map(fn (string $address): string => Str::lower($address))->flip()->all();
    }

    public function list(): array
    {
        return DB::table('mkt_email_blocks')->whereNotNull('blocked_at')->orderByDesc('blocked_at')->limit(200)->get()
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'address' => (string) $row->address,
                'reason' => (string) $row->reason,
                'reason_label' => self::REASONS[$row->reason] ?? (string) $row->reason,
                'soft_bounces' => (int) $row->soft_bounces,
                'detail' => $row->detail,
                'blocked_at' => $row->blocked_at,
            ])->all();
    }

    public function hard(string $address, string $reason, ?string $detail, CarbonInterface $at): bool
    {
        $address = Str::lower(trim($address));
        $row = DB::table('mkt_email_blocks')->whereRaw('lower(address) = ?', [$address])->lockForUpdate()->first(['id', 'blocked_at']);

        if ($row !== null && $row->blocked_at !== null) {
            DB::table('mkt_email_blocks')->where('id', $row->id)->update(['last_event_at' => $at, 'updated_at' => now()]);

            return false;
        }

        $values = ['reason' => $reason, 'blocked_at' => $at, 'detail' => $this->clip($detail), 'last_event_at' => $at, 'updated_at' => now()];
        $row === null
            ? DB::table('mkt_email_blocks')->insert(['id' => (string) Str::uuid7(), 'address' => $address, ...$values])
            : DB::table('mkt_email_blocks')->where('id', $row->id)->update($values);
        $this->audit->log('Correo bloqueado', $address, 'bloquear', null, self::REASONS[$reason] ?? $reason);

        return true;
    }

    public function soft(string $address, int $limit, ?string $detail, CarbonInterface $at): bool
    {
        $address = Str::lower(trim($address));
        $row = DB::table('mkt_email_blocks')->whereRaw('lower(address) = ?', [$address])->lockForUpdate()->first(['id', 'soft_bounces', 'blocked_at']);

        if ($row !== null && $row->blocked_at !== null) {
            return false;
        }

        $count = (int) ($row->soft_bounces ?? 0) + 1;
        $blocked = $count >= $limit;
        $values = ['reason' => 'rebotes_temporales', 'soft_bounces' => $count, 'blocked_at' => $blocked ? $at : null, 'detail' => $this->clip($detail), 'last_event_at' => $at, 'updated_at' => now()];
        $row === null
            ? DB::table('mkt_email_blocks')->insert(['id' => (string) Str::uuid7(), 'address' => $address, ...$values])
            : DB::table('mkt_email_blocks')->where('id', $row->id)->update($values);

        if ($blocked) {
            $this->audit->log('Correo bloqueado', $address, 'bloquear', null, self::REASONS['rebotes_temporales']." ({$count})");
        }

        return $blocked;
    }

    public function delivered(string $address): void
    {
        DB::table('mkt_email_blocks')->whereRaw('lower(address) = ?', [Str::lower(trim($address))])->whereNull('blocked_at')->delete();
    }

    public function unblock(string $id): void
    {
        $row = Str::isUuid($id) ? DB::table('mkt_email_blocks')->where('id', $id)->whereNotNull('blocked_at')->first(['id', 'address', 'reason']) : null;

        if ($row === null) {
            throw ApiException::notFound('La dirección no está bloqueada.');
        }

        DB::table('mkt_email_blocks')->where('id', $row->id)->delete();
        $this->audit->log('Correo bloqueado', (string) $row->address, 'desbloquear', self::REASONS[$row->reason] ?? (string) $row->reason, 'Puede volver a recibir correos');
    }

    private function clip(?string $detail): ?string
    {
        $detail = trim((string) $detail);

        return $detail === '' ? null : mb_substr($detail, 0, 300);
    }
}
