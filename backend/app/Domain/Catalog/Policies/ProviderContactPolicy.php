<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Policies;

use App\Domain\Shared\Policies\PermissionPolicy;

final class ProviderContactPolicy extends PermissionPolicy
{
    protected const VIEW = ['catalog.providers.manage', 'finance.payables', 'catalog.products.update'];

    protected const MANAGE = ['catalog.providers.manage'];
}
