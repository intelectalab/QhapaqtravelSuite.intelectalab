<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Iam\Support\EmailChange;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Tenant;

final class ChangeAdminEmail
{
    public function __construct(
        private readonly PlatformSession $session,
        private readonly EmailChange $change,
    ) {}

    public function __invoke(Tenant $tenant, string $userCode, string $email, string $reason, PlatformUser $actor): string
    {
        $admin = $this->change->target($tenant, $userCode, true);
        $new = $this->change->normalize($admin, $email, 'TEN-BR-13', 'TEN-BR-03');

        $this->change->apply($tenant, $admin, $new, fn (string $old) => $this->session->log('Tenant', $tenant->code, 'cambio_correo_admin', "{$admin->name} · {$old}", "{$new} · {$reason}", $actor));

        return $this->change->deliver($tenant, $admin, $new, (string) $admin->id);
    }
}
