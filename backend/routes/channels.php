<?php

declare(strict_types=1);

use App\Domain\Iam\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('tenant.{tenant}.user.{user}', fn (User $current, string $tenant, string $user): bool => (string) $current->getAttribute('tenant_id') === $tenant && (string) $current->getKey() === $user);
