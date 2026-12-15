<?php

declare(strict_types=1);

namespace App\Domain\Channels\Policies;

use App\Domain\Shared\Policies\PermissionPolicy;

final class EcommercePassengerPolicy extends PermissionPolicy
{
    protected const VIEW = ['channels.ecommerce.manage'];

    protected const MANAGE = ['channels.ecommerce.manage'];
}
