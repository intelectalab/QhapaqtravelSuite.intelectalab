<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Admin\Support\NotificationLog;
use App\Domain\Iam\Models\AccessToken;
use App\Domain\Iam\Models\User;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\SupportAccess;
use App\Domain\Platform\Support\SupportSessions;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;

final class EnterTenant
{
    private const CONNECTION = 'pgsql_platform';

    public const EVENT = 'soporte.ingreso';

    public function __construct(
        private readonly PlatformSession $session,
        private readonly SupportSessions $sessions,
        private readonly TenantDatabase $tenants,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly NotificationLog $notifications,
    ) {}

    public function __invoke(Tenant $tenant, string $reason, PlatformUser $actor): array
    {
        if ($tenant->isSuspended()) {
            throw ApiException::conflict('TEN-BR-14', 'La agencia está suspendida. Reactívala antes de entrar.');
        }

        $admins = $this->admins($tenant);
        $admin = $admins->first() ?? throw ApiException::unprocessable('TEN-BR-14', 'La agencia no tiene un administrador activo con quien entrar.');
        $id = (string) Str::uuid7();
        $plain = Str::random(48);
        $expires = AccessToken::expiresAfter(SupportAccess::MINUTES);

        try {
            $token = DB::connection(self::CONNECTION)->transaction(function () use ($tenant, $reason, $actor, $admins, $admin, $id, $plain, $expires): AccessToken {
                $this->sessions->revoke((string) $actor->getKey(), (string) $tenant->getKey());
                $this->session->log('Tenant', $tenant->code, 'soporte_entro', after: "{$admin->name} · {$reason}", actor: $actor);
                $token = $this->tenants->run((string) $tenant->getKey(), function () use ($tenant, $reason, $actor, $admins, $admin, $id, $plain, $expires): AccessToken {
                    $token = $this->issue((string) $admin->id, $actor, $plain, $expires);
                    $this->audit->log('Sesión', $tenant->code, 'soporte_entro', after: "{$admin->name} · {$reason}", evidence: ['support_as' => $admin->code], actor: $actor);
                    $admins->each(fn (object $person) => $this->notify((string) $person->id, (string) $admin->name, $reason, $actor, $id));

                    return $token;
                });
                $this->sessions->open([
                    'id' => $id,
                    'tenant_id' => $tenant->getKey(),
                    'platform_user_id' => $actor->getKey(),
                    'as_user_id' => $admin->id,
                    'token_id' => $token->getKey(),
                    'reason' => $reason,
                    'started_at' => now(),
                    'expires_at' => $expires,
                    'ip' => Request::ip(),
                ]);

                return $token;
            });
        } finally {
            $this->context->clear();
        }

        return [
            'token' => $token->getKey().'|'.$plain,
            'expires_at' => $expires->toIso8601String(),
            'tenant' => ['code' => $tenant->code, 'name' => $tenant->commercial_name],
            'user' => ['code' => $admin->code, 'name' => $admin->name],
            'home' => (string) config('access.roles.tenant_admin.home'),
        ];
    }

    private function admins(Tenant $tenant): Collection
    {
        return DB::connection(self::CONNECTION)->table('iam_users as u')
            ->join('model_has_roles as mr', 'mr.model_id', '=', 'u.id')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('u.tenant_id', $tenant->getKey())->where('r.name', 'tenant_admin')->where('u.status', 'activo')->whereNull('u.deleted_at')
            ->orderBy('u.code')->get(['u.id', 'u.code', 'u.name']);
    }

    private function issue(string $userId, PlatformUser $actor, string $plain, CarbonImmutable $expires): AccessToken
    {
        $user = User::query()->findOrFail($userId);
        $token = $user->tokens()->create([
            'tenant_id' => $user->tenant_id,
            'name' => SupportAccess::tokenName((string) $actor->getKey()),
            'token' => hash('sha256', $plain),
            'abilities' => ['*', SupportAccess::ABILITY],
            'experience' => 'backoffice',
            'expires_at' => $expires,
            'device_name' => mb_substr((string) $actor->name, 0, 120),
            'ip' => Request::ip(),
        ]);
        assert($token instanceof AccessToken);
        $token->forceFill(['mfa_verified_at' => now()])->save();

        return $token;
    }

    private function notify(string $userId, string $as, string $reason, PlatformUser $actor, string $sessionId): void
    {
        $this->notifications->record([
            'event_code' => self::EVENT,
            'channel' => 'portal',
            'recipient_user_id' => $userId,
            'subject' => 'Soporte entró a tu cuenta',
            'body_rendered' => "{$actor->name} entró con el acceso de {$as} por un máximo de 2 horas. Motivo: {$reason}",
            'source_type' => 'support_session',
            'source_id' => $sessionId,
        ]);
    }
}
