<?php

declare(strict_types=1);

namespace App\Domain\Operations\Policies;

use App\Domain\Shared\Policies\PermissionPolicy;

final class DriverPolicy extends PermissionPolicy
{
    protected const VIEW = ['operations.view', 'operations.assign'];

    protected const MANAGE = ['operations.assign'];
}
