<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Iam\Models\Role;
use App\Domain\Iam\Models\Sede;
use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\ReadablePassword;
use App\Domain\Iam\Support\StaffSeats;
use App\Domain\Iam\Support\UserCodes;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\EffectiveLimits;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

final class CreateAgencyUser extends Command
{
    protected $signature = 'agencia:usuario
        {subdominio : Subdominio de la agencia, por ejemplo andes}
        {correo : Correo con el que entrará}
        {nombre : Nombre del usuario}
        {rol=tenant_admin : Rol de la agencia, por ejemplo tenant_admin o sales}';

    protected $description = 'Crea un usuario activo en una agencia con una contraseña generada, sin enviar invitación. La contraseña solo se muestra una vez.';

    public function handle(TenantDatabase $database, UserCodes $codes, AuditLogger $audit): int
    {
        $email = Str::lower(trim((string) $this->argument('correo')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('El correo no es válido.');

            return self::FAILURE;
        }

        $tenantId = DB::connection('pgsql_platform')->table('tenants')->where('subdomain', Str::lower(trim((string) $this->argument('subdominio'))))->value('id');
        $tenant = $tenantId === null ? null : Tenant::on('pgsql_platform')->find($tenantId);

        if ($tenant === null) {
            $this->error('No existe una agencia con ese subdominio.');

            return self::FAILURE;
        }

        if (DB::connection('pgsql_platform')->table('iam_users')->whereRaw('lower(email) = ?', [$email])->whereNull('deleted_at')->exists()) {
            $this->error('Ese correo ya pertenece a un usuario de una agencia.');

            return self::FAILURE;
        }

        $password = ReadablePassword::make();
        $tenantId = (string) $tenant->getKey();
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenantId);

        try {
            $code = $database->run($tenantId, function () use ($tenant, $tenantId, $email, $password, $codes, $audit): string {
                $role = Role::query()->where('name', (string) $this->argument('rol'))->whereIn('scope', ['tenant', 'mobile'])->where('name', '<>', 'super_admin')->first()
                    ?? throw new RuntimeException('Ese rol no existe en la agencia.');
                $sede = Sede::query()->orderBy('created_at')->first() ?? throw new RuntimeException('La agencia no tiene sedes.');
                $limit = EffectiveLimits::limit($tenantId, (string) $tenant->plan_id, 'users');
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['iam-seats:'.$tenantId]);
                $used = StaffSeats::count(DB::table('iam_users'));

                if ($limit !== null && $used >= (int) $limit) {
                    throw new RuntimeException("El plan permite {$limit} usuarios y ya tiene {$used}.");
                }

                $user = User::query()->create([
                    'code' => $codes->next(),
                    'name' => trim((string) $this->argument('nombre')),
                    'email' => $email,
                    'password' => $password,
                    'sede_id' => $sede->getKey(),
                    'status' => 'activo',
                    'mfa_enabled' => false,
                    'mfa_required' => false,
                    'email_verified_at' => now(),
                ]);
                $user->syncRoles([$role]);
                $audit->log('Usuario', $user->code, 'crear', after: "{$email} · {$role->display_name} · desde el servidor");

                return $user->code;
            });
        } catch (UniqueConstraintViolationException) {
            $this->error('Ese correo ya pertenece a un usuario de una agencia.');

            return self::FAILURE;
        } catch (RuntimeException $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }

        $this->table(['Agencia', 'Código', 'Correo', 'Contraseña'], [[$tenant->commercial_name, $code, $email, $password]]);
        $this->warn('Guarda la contraseña ahora: no se vuelve a mostrar.');

        return self::SUCCESS;
    }
}
