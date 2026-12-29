<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Iam\Models\AccessToken;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SupportSessions
{
    private const CONNECTION = 'pgsql_platform';

    private const TABLE = 'platform_support_sessions';

    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    public function open(array $values): void
    {
        $this->db()->table(self::TABLE)->insert($values);
    }

    public function describe(?AccessToken $token): ?array
    {
        $row = $token === null ? null : $this->db()->table(self::TABLE.' as s')->join('platform_users as p', 'p.id', '=', 's.platform_user_id')
            ->where('s.token_id', $token->getKey())->first(['p.name', 's.reason', 's.expires_at']);

        return $row === null ? null : [
            'by' => $row->name,
            'reason' => $row->reason,
            'expires_at' => Carbon::parse($row->expires_at)->toIso8601String(),
        ];
    }

    public function close(AccessToken $token): string
    {
        $tenant = $this->context->tenant();
        $as = (string) $token->tokenable()->value('name');
        $this->audit->log('Sesión', (string) $tenant->code, 'soporte_salio', after: $as);
        $token->delete();
        $operator = SupportAccess::operatorId($token);

        $this->db()->transaction(function () use ($token, $tenant, $as, $operator): void {
            $this->db()->table(self::TABLE)->where('token_id', $token->getKey())->whereNull('ended_at')->update(['ended_at' => now()]);
            $this->context->clear();

            try {
                $this->audit->log('Tenant', (string) $tenant->code, 'soporte_salio', after: $as, actor: $this->operator($operator), connection: self::CONNECTION);
            } finally {
                $this->context->set($tenant);
            }
        });

        return (string) $tenant->code;
    }

    public function revoke(string $operatorId, ?string $tenantId = null): void
    {
        $this->db()->table('personal_access_tokens')->where('name', SupportAccess::tokenName($operatorId))
            ->when($tenantId, fn ($query, string $id) => $query->where('tenant_id', $id))->delete();
        $this->db()->table(self::TABLE)->where('platform_user_id', $operatorId)->whereNull('ended_at')
            ->when($tenantId, fn ($query, string $id) => $query->where('tenant_id', $id))->update(['ended_at' => now()]);
    }

    private function operator(string $id): ?PlatformUser
    {
        return PlatformUser::query()->find($id);
    }

    private function db(): ConnectionInterface
    {
        return DB::connection(self::CONNECTION);
    }
}
