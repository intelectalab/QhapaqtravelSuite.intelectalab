<?php

use App\Domain\Iam\Models\AccessToken;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

function tandaDConsole(string $role): PlatformUser
{
    app(TenantContext::class)->clear();
    $user = platformUser()->replicate();
    $user->forceFill(['email' => $role.'-'.bin2hex(random_bytes(3)).'@kipucontrol.com', 'name' => 'Consola '.$role, 'role' => $role])->save();
    $plain = DB::connection('pgsql_platform')->transaction(function () use ($user) {
        $token = AccessToken::on('pgsql_platform')->forceCreate([
            'tokenable_type' => $user->getMorphClass(),
            'tokenable_id' => $user->getKey(),
            'name' => 'pest',
            'token' => hash('sha256', $secret = 'pest-d-'.bin2hex(random_bytes(16))),
            'abilities' => ['*'],
            'experience' => 'platform',
            'expires_at' => now()->addHour(),
            'mfa_verified_at' => now(),
        ]);

        return $token->getKey().'|'.$secret;
    });
    useToken($plain);

    return $user;
}

function tandaDPlatformAudit(string $entity, string $action, ?string $entityId = null): bool
{
    return DB::connection('pgsql_platform')->table('audit_events')->whereNull('tenant_id')->where('entity', $entity)->where('action', $action)->when($entityId !== null, fn ($query) => $query->where('entity_id', $entityId))->exists();
}

function tandaDAudit(array $where): bool
{
    return withinTenant(tenantA(), fn () => DB::table('audit_events')->where($where)->exists());
}
