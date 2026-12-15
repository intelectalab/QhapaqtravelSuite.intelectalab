<?php

declare(strict_types=1);

namespace App\Domain\Operations\Policies;

use App\Domain\Shared\Policies\PermissionPolicy;

final class RoomingSendPolicy extends PermissionPolicy
{
    protected const VIEW = ['operations.view'];

    protected const MANAGE = ['operations.assign'];
}
