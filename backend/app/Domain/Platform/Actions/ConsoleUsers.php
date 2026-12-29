<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ConsoleInvitations;
use App\Domain\Platform\Support\PlatformAccess;
use App\Domain\Platform\Support\SupportSessions;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class ConsoleUsers
{
    private const ENTITY = 'Usuario de la consola';

    public function __construct(private readonly PlatformSession $session, private readonly ConsoleInvitations $invitations, private readonly SupportSessions $support) {}

    public function overview(PlatformUser $viewer): array
    {
        $users = PlatformUser::query()->orderByRaw("case status when 'activo' then 0 when 'invitado' then 1 else 2 end")->orderBy('name')->get();

        return [
            'users' => $users->map(fn (PlatformUser $user): array => $this->row($user, $viewer))->values()->all(),
            'roles' => PlatformAccess::roles(),
            'kpis' => [
                'active' => $users->where('status', 'activo')->count(),
                'invited' => $users->where('status', 'invitado')->count(),
                'inactive' => $users->where('status', 'inactivo')->count(),
                'super_admins' => $users->where('status', 'activo')->where('role', PlatformUser::SUPER_ADMIN)->count(),
            ],
        ];
    }

    public function invite(array $data, PlatformUser $actor): array
    {
        $email = Str::lower(trim((string) $data['email']));

        if (PlatformUser::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ApiException::conflict('EMAIL_TAKEN', 'Ya hay un usuario de la consola con ese correo.');
        }

        if ($this->db()->table('iam_users')->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ApiException::conflict('EMAIL_IN_AGENCY', 'Ese correo ya entra a una agencia. Usa otro correo para la consola.');
        }

        [$user, $token] = $this->db()->transaction(function () use ($data, $email, $actor): array {
            $user = PlatformUser::query()->forceCreate([
                'name' => trim((string) $data['name']),
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
                'role' => $data['role'],
                'status' => 'invitado',
                'mfa_exempt' => (bool) ($data['mfa_exempt'] ?? false),
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
            $token = $this->invitations->create($user, $actor);
            $this->session->log(self::ENTITY, $email, 'invitar', null, $user->roleLabel().' · '.self::codeLabel($user->isMfaExempt()), $actor);

            return [$user, $token];
        });
        $this->invitations->send($user, $token);

        return $this->row($user->fresh() ?? $user, $actor);
    }

    public function update(string $id, array $data, PlatformUser $actor): array
    {
        return $this->db()->transaction(function () use ($id, $data, $actor): array {
            $user = $this->find($id, lock: true);
            $role = (string) ($data['role'] ?? $user->roleName());
            $name = trim((string) ($data['name'] ?? $user->name));
            $exempt = (bool) ($data['mfa_exempt'] ?? $user->isMfaExempt());
            $exemptChanged = $exempt !== $user->isMfaExempt();

            if ($role !== $user->roleName()) {
                $this->ensureNotSelf($user, $actor, 'No puedes cambiar tu propio rol. Pide a otro Super Admin que lo haga.');
                $this->ensureAnotherSuperAdmin($user, 'Debe quedar al menos un Super Admin activo.');
                $this->support->revoke((string) $user->getKey());
            }

            if ($role === $user->roleName() && $name === $user->name && ! $exemptChanged) {
                throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
            }

            $before = "{$user->name} · {$user->roleLabel()}";
            $profileChanged = $role !== $user->roleName() || $name !== $user->name;
            $user->forceFill(['name' => $name, 'role' => $role, 'mfa_exempt' => $exempt, 'updated_by' => $actor->getKey()])->save();

            if ($profileChanged) {
                $this->session->log(self::ENTITY, (string) $user->email, 'editar', $before, "{$user->name} · {$user->roleLabel()}", $actor);
            }

            if ($exemptChanged) {
                $this->session->log(self::ENTITY, (string) $user->email, $exempt ? 'quitar_codigo' : 'exigir_codigo', self::codeLabel(! $exempt), self::codeLabel($exempt), $actor);
            }

            return $this->row($user, $actor);
        });
    }

    public function changeStatus(string $id, bool $active, PlatformUser $actor): array
    {
        return $this->db()->transaction(function () use ($id, $active, $actor): array {
            $user = $this->find($id, lock: true);

            if ($active) {
                if ($user->status !== 'inactivo') {
                    throw ApiException::conflict('INVALID_TRANSITION', 'Solo se reactiva un usuario desactivado.');
                }
                $status = $user->hasMfa() || $user->last_login_at !== null ? 'activo' : 'invitado';
            } else {
                if ($user->status === 'inactivo') {
                    throw ApiException::conflict('INVALID_TRANSITION', 'Este usuario ya está desactivado.');
                }
                $this->ensureNotSelf($user, $actor, 'No puedes desactivar tu propio usuario.');
                $this->ensureAnotherSuperAdmin($user, 'Debe quedar al menos un Super Admin activo.');
                $status = 'inactivo';
                $user->tokens()->delete();
                $this->support->revoke((string) $user->getKey());
            }

            $before = $user->status;
            $user->forceFill(['status' => $status, 'updated_by' => $actor->getKey()])->save();
            $this->session->log(self::ENTITY, (string) $user->email, $active ? 'reactivar' : 'desactivar', $before, $status, $actor);

            return $this->row($user, $actor);
        });
    }

    public function resendInvitation(string $id, PlatformUser $actor): array
    {
        $user = $this->find($id);

        if ($user->status !== 'invitado') {
            throw ApiException::conflict('INVALID_TRANSITION', 'Solo se reenvía la invitación a quien todavía no activó su cuenta.');
        }

        $token = $this->db()->transaction(function () use ($user, $actor): string {
            $token = $this->invitations->create($user, $actor);
            $this->session->log(self::ENTITY, (string) $user->email, 'reenviar_invitacion', null, null, $actor);

            return $token;
        });
        $this->invitations->send($user, $token);

        return $this->row($user, $actor);
    }

    public function resetMfa(string $id, PlatformUser $actor): array
    {
        return $this->db()->transaction(function () use ($id, $actor): array {
            $user = $this->find($id, lock: true);
            $this->ensureNotSelf($user, $actor, 'No puedes reiniciar tu propia verificación en dos pasos.');

            if (! $user->hasMfa()) {
                throw ApiException::conflict('MFA_NOT_ENROLLED', 'Este usuario todavía no configuró la verificación en dos pasos.');
            }

            $user->forceFill(['mfa_secret' => null, 'updated_by' => $actor->getKey()])->save();
            $user->tokens()->delete();
            $this->support->revoke((string) $user->getKey());
            $this->session->log(self::ENTITY, (string) $user->email, 'reiniciar_mfa', 'configurada', 'pendiente', $actor);

            return $this->row($user, $actor);
        });
    }

    public function showInvitation(string $token): array
    {
        $invitation = $this->invitation($token);

        return ['name' => $invitation->name, 'email' => $invitation->email, 'role_label' => (string) config('access.platform_roles.'.$invitation->role.'.label', $invitation->role), 'require_mfa' => ! (bool) $invitation->mfa_exempt, 'expires_at' => Carbon::parse($invitation->expires_at)->toIso8601String()];
    }

    public function acceptInvitation(string $token, string $password): array
    {
        $invitation = $this->invitation($token);

        $this->db()->transaction(function () use ($invitation, $password): void {
            $this->db()->table('platform_users')->where('id', $invitation->user_id)->update(['password' => Hash::make($password), 'status' => 'activo', 'updated_at' => now()]);
            $this->db()->table('platform_user_invitations')->where('id', $invitation->id)->update(['accepted_at' => now()]);
            $this->session->log(self::ENTITY, (string) $invitation->email, 'aceptar_invitacion', 'invitado', 'activo');
        });

        return ['email' => $invitation->email, 'home' => (string) config('access.platform_roles.'.$invitation->role.'.home', '/plataforma/inicio')];
    }

    private function invitation(string $token): object
    {
        $invitation = $this->db()->table('platform_user_invitations as i')->join('platform_users as u', 'u.id', '=', 'i.user_id')
            ->where('i.token_hash', hash('sha256', $token))
            ->first(['i.id', 'i.user_id', 'i.expires_at', 'i.accepted_at', 'u.name', 'u.email', 'u.role', 'u.status', 'u.mfa_exempt'])
            ?? throw ApiException::notFound('Este enlace de invitación no existe.');

        if ($invitation->accepted_at !== null) {
            throw ApiException::conflict('INVITATION_USED', 'Esta invitación ya se usó. Inicia sesión con tu correo y contraseña.');
        }

        if (now()->greaterThanOrEqualTo(Carbon::parse($invitation->expires_at))) {
            throw ApiException::conflict('INVITATION_EXPIRED', 'Esta invitación venció. Pide a un Super Admin que te envíe una nueva.');
        }

        if ($invitation->status !== 'invitado') {
            throw ApiException::conflict('INVITATION_REVOKED', 'Esta invitación ya no es válida. Pide a un Super Admin que revise tu acceso.');
        }

        return $invitation;
    }

    private function row(PlatformUser $user, PlatformUser $viewer): array
    {
        $pending = $user->status === 'invitado' ? $this->invitations->pending($user) : null;

        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->roleName(),
            'role_label' => $user->roleLabel(),
            'status' => $user->status,
            'has_mfa' => $user->hasMfa(),
            'mfa_exempt' => $user->isMfaExempt(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'invitation_expires_at' => $pending ? Carbon::parse($pending->expires_at)->toIso8601String() : null,
            'is_me' => $user->getKey() === $viewer->getKey(),
            'created_at' => Carbon::parse($user->created_at)->toIso8601String(),
        ];
    }

    private static function codeLabel(bool $exempt): string
    {
        return $exempt ? 'sin código' : 'con código';
    }

    private function find(string $id, bool $lock = false): PlatformUser
    {
        if (! Str::isUuid($id)) {
            throw ApiException::notFound('El usuario no existe.');
        }

        $query = PlatformUser::query()->whereKey($id);

        return ($lock ? $query->lock('for no key update') : $query)->first() ?? throw ApiException::notFound('El usuario no existe.');
    }

    private function ensureNotSelf(PlatformUser $user, PlatformUser $actor, string $message): void
    {
        if ($user->getKey() === $actor->getKey()) {
            throw ApiException::conflict('SELF_CHANGE', $message);
        }
    }

    private function ensureAnotherSuperAdmin(PlatformUser $user, string $message): void
    {
        if ($user->roleName() !== PlatformUser::SUPER_ADMIN || ! $user->isActive()) {
            return;
        }

        $others = PlatformUser::query()->where('role', PlatformUser::SUPER_ADMIN)->where('status', 'activo')->whereKeyNot($user->getKey())->lock('for no key update')->pluck('id');

        if ($others->isEmpty()) {
            throw ApiException::conflict('LAST_SUPER_ADMIN', $message);
        }
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
