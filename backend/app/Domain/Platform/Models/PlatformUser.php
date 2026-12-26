<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use App\Domain\Iam\Support\MfaPolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

final class PlatformUser extends Authenticatable
{
    use HasApiTokens;
    use HasUuids;

    public const SUPER_ADMIN = 'super_admin';

    protected $connection = 'pgsql_platform';

    protected $table = 'platform_users';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $hidden = ['password', 'mfa_secret', 'preferences'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'last_login_at' => 'immutable_datetime',
            'mfa_exempt' => 'boolean',
            'preferences' => 'array',
        ];
    }

    public function isMfaExempt(): bool
    {
        return (bool) $this->mfa_exempt;
    }

    public function asksForCode(): bool
    {
        return ! $this->isMfaExempt() && ($this->roleName() === self::SUPER_ADMIN || app(MfaPolicy::class)->platform()['console']);
    }

    public function isActive(): bool
    {
        return $this->status === 'activo';
    }

    public function hasMfa(): bool
    {
        return (string) $this->mfa_secret !== '';
    }

    public function roleName(): string
    {
        return (string) ($this->role ?: self::SUPER_ADMIN);
    }

    public function roleLabel(): string
    {
        return (string) config('access.platform_roles.'.$this->roleName().'.label', $this->roleName());
    }

    public function home(): string
    {
        return (string) config('access.platform_roles.'.$this->roleName().'.home', '/plataforma/inicio');
    }

    public function platformPermissions(): array
    {
        if (! $this->isActive()) {
            return [];
        }

        return array_values(array_intersect((array) config('access.platform_roles.'.$this->roleName().'.permissions', []), (array) config('access.platform_permissions', [])));
    }

    public function hasPlatformPermission(string $permission): bool
    {
        return in_array($permission, $this->platformPermissions(), true);
    }
}
