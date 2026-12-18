<?php

declare(strict_types=1);

namespace App\Domain\Iam\Actions;

use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\EmailChange;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;

final class ChangeUserEmail
{
    public function __construct(
        private readonly EmailChange $change,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function __invoke(string $code, string $email, string $reason, User $actor): string
    {
        $tenant = $this->context->tenant();
        $user = $this->change->target($tenant, $code, false);

        if ((string) $user->id === (string) $actor->getKey()) {
            throw ApiException::forbidden('USR-BR-12', 'No puedes cambiar tu propio correo. Pídeselo a otro administrador de la agencia.', ['admin.users.manage']);
        }

        $new = $this->change->normalize($user, $email, 'USR-BR-12', 'USR-BR-01');

        $this->change->apply($tenant, $user, $new, fn (string $old) => $this->audit->log('Usuario', (string) $user->code, 'cambio_correo', $old, "{$new} · {$reason}", actor: $actor, connection: EmailChange::CONNECTION));

        return $this->change->deliver($tenant, $user, $new, (string) $actor->getKey());
    }
}
