<?php

declare(strict_types=1);

namespace App\Domain\Shared\Policies;

use App\Domain\Iam\Models\User;
use Illuminate\Database\Eloquent\Model;

abstract class PermissionPolicy
{
    protected const VIEW = [];

    protected const MANAGE = [];

    public function viewAny(User $user): bool
    {
        return $this->any($user, static::VIEW);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->any($user, static::VIEW);
    }

    public function create(User $user): bool
    {
        return $this->any($user, static::MANAGE);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->any($user, static::MANAGE);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->any($user, static::MANAGE);
    }

    protected function any(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }
}
