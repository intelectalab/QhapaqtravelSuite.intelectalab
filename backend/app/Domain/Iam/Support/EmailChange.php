<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Mail\QueuedMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EmailChange
{
    public const CONNECTION = 'pgsql_platform';

    public function __construct(
        private readonly Invitations $invitations,
        private readonly QueuedMail $mail,
    ) {}

    public function target(Tenant $tenant, string $code, bool $adminsOnly): object
    {
        $user = DB::connection(self::CONNECTION)->table('iam_users')
            ->where('tenant_id', $tenant->getKey())->where('code', $code)->whereNull('deleted_at')
            ->first(['id', 'code', 'name', 'email', 'status']);

        if ($user === null || ($adminsOnly && ! $this->isAdmin((string) $user->id))) {
            throw ApiException::notFound($adminsOnly ? 'Ese administrador no existe en la agencia.' : 'El usuario no existe.');
        }

        return $user;
    }

    public function normalize(object $user, string $email, string $sameRule, string $takenRule): string
    {
        $new = Str::lower(trim($email));

        if ($new === Str::lower((string) $user->email)) {
            throw ApiException::unprocessable($sameRule, 'El correo nuevo es igual al actual.', ['field' => 'email']);
        }

        if (DB::connection(self::CONNECTION)->table('iam_users')->whereRaw('lower(email) = ?', [$new])->whereNull('deleted_at')->exists()) {
            throw ApiException::unprocessable($takenRule, 'Ese correo ya pertenece a otro usuario de la plataforma.', ['field' => 'email']);
        }

        return $new;
    }

    public function apply(Tenant $tenant, object $user, string $new, callable $audit): void
    {
        $db = DB::connection(self::CONNECTION);
        $old = Str::lower((string) $user->email);

        $db->transaction(function () use ($db, $tenant, $user, $old, $new, $audit): void {
            $db->table('iam_users')->where('id', $user->id)->update(['email' => $new, 'updated_at' => now()]);
            $db->table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->where('tokenable_id', $user->id)->delete();
            $db->table('tenants')->where('id', $tenant->getKey())->whereRaw('lower(admin_email) = ?', [$old])->update(['admin_email' => $new, 'updated_at' => now()]);
            $db->table('subscriptions')->where('tenant_id', $tenant->getKey())->whereRaw('lower(billing_email) = ?', [$old])->update(['billing_email' => $new]);
            $audit($old);
        });
    }

    public function deliver(Tenant $tenant, object $user, string $new, string $invitedBy): string
    {
        $agency = (string) $tenant->commercial_name;

        if ($user->status === 'pendiente') {
            $previous = DB::getDefaultConnection();
            DB::setDefaultConnection(self::CONNECTION);

            try {
                $model = User::query()->withoutGlobalScopes()->findOrFail($user->id);
                $token = $this->invitations->create($model, (string) $tenant->getKey(), $invitedBy, $model->mfaMandatory());
            } finally {
                DB::setDefaultConnection($previous);
            }

            $this->invitations->send((string) $tenant->getKey(), $new, (string) $user->name, $agency, $token, $this->isAdmin((string) $user->id));

            return 'invitacion';
        }

        $old = Str::lower((string) $user->email);
        $subject = ProductName::text("Cambio del correo de acceso · {$agency}");
        $body = ProductName::text("Hola {$user->name}:\n\nEl correo con el que ingresas a {producto} en {$agency} cambió de {$old} a {$new}. Desde ahora inicia sesión con el correo nuevo y tu misma contraseña.\n\nSi no pediste este cambio, comunícate de inmediato con el administrador de tu agencia.");

        $this->mail->send($new, (string) $user->name, $subject, $body);
        $this->mail->send($old, (string) $user->name, $subject, $body);

        return 'aviso';
    }

    private function isAdmin(string $userId): bool
    {
        return DB::connection(self::CONNECTION)->table('model_has_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('mr.model_id', $userId)->where('r.name', 'tenant_admin')->exists();
    }
}
