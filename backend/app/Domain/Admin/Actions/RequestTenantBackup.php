<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Sequences\SequenceService;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Jobs\BuildTenantBackup;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RequestTenantBackup
{
    public const RETENTION_DAYS = 7;

    public const TRIGGERS = ['manual' => 'Pedido por', 'programado' => 'Automático', 'cancelacion' => 'Al cancelar la suscripción', 'extraccion' => 'Extraído por la plataforma'];

    public function __construct(
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function handle(?string $userId, string $trigger, ?string $idempotencyKey = null, ?DateTimeInterface $expiresAt = null): string
    {
        $tenantId = $this->context->idOrFail();

        return DB::transaction(function () use ($userId, $trigger, $idempotencyKey, $expiresAt, $tenantId): string {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["{$tenantId}:tenant_backups"]);

            if ($idempotencyKey !== null) {
                $existing = DB::table('tenant_backups')->where('idempotency_key', $idempotencyKey)->value('code');

                if ($existing !== null) {
                    return (string) $existing;
                }
            }

            $running = DB::table('tenant_backups')->whereIn('status', ['en_cola', 'procesando'])->value('code');

            if ($running !== null) {
                throw ApiException::conflict('BACKUP_IN_PROGRESS', "Ya hay un respaldo en curso ({$running}). Espera a que termine para pedir otro.", ['code' => $running]);
            }

            $id = (string) Str::uuid7();
            $code = $this->sequences->next('tenant_backup');

            try {
                DB::table('tenant_backups')->insert([
                    'id' => $id,
                    'code' => $code,
                    'trigger' => $trigger,
                    'status' => 'en_cola',
                    'requested_by' => $userId,
                    'idempotency_key' => $idempotencyKey,
                    'created_at' => now(),
                    'expires_at' => $expiresAt ?? now()->addDays(self::RETENTION_DAYS),
                ]);
            } catch (QueryException $exception) {
                if ($exception->getCode() === '23505') {
                    throw ApiException::conflict('BACKUP_IN_PROGRESS', 'Ya hay un respaldo en curso. Espera a que termine para pedir otro.');
                }

                throw $exception;
            }

            $this->audit->log('Respaldo', $code, 'respaldo_solicitado', null, self::TRIGGERS[$trigger] ?? $trigger);
            dispatch((new BuildTenantBackup($id))->forTenant($tenantId))->afterCommit();

            return $code;
        });
    }
}
