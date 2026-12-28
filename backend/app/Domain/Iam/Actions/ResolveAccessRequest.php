<?php

declare(strict_types=1);

namespace App\Domain\Iam\Actions;

use App\Domain\Admin\Support\NotificationLog;
use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\AccessMap;
use App\Domain\Iam\Support\AccessRequestDirectory;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ResolveAccessRequest
{
    public function __construct(
        private readonly AccessMap $access,
        private readonly AccessRequestDirectory $directory,
        private readonly UserAdmin $users,
        private readonly NotificationLog $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function grant(string $id, ?string $role, ?string $note, User $actor): void
    {
        DB::transaction(function () use ($id, $role, $note, $actor): void {
            [$request, $user] = $this->pending($id, $actor);
            $given = null;

            if ($role !== null) {
                if (! $this->directory->opens($role, (string) $request->path)) {
                    throw ApiException::unprocessable('ACCESS_ROLE_INVALID', 'Ese rol no abre la pantalla pedida. Elige uno de la lista.', ['field' => 'role']);
                }

                $this->users->changeRole((string) $user->code, $role, $actor);
                $given = $user->fresh()?->primaryRole()?->display_name;
            } elseif (! $this->access->allows($user, (string) $request->path)) {
                throw ApiException::unprocessable('ACCESS_NOT_GRANTED', "{$user->name} todavía no puede abrir esta pantalla. Elige un rol que la incluya o ajusta los permisos de su rol y vuelve a atender la solicitud.", ['field' => 'role']);
            }

            $note = $this->clean($note) ?? ($given === null ? null : "Nuevo rol: {$given}");
            $this->close($request, $user, 'atendida', $note, $actor);
            $this->audit->log('Acceso', (string) $request->path, 'atender_solicitud', 'pendiente', implode(' · ', array_filter(["{$user->code} {$user->name}", $note])));
        });
    }

    public function reject(string $id, string $reason, User $actor): void
    {
        DB::transaction(function () use ($id, $reason, $actor): void {
            [$request, $user] = $this->pending($id, $actor);
            $this->close($request, $user, 'rechazada', $this->clean($reason), $actor);
            $this->audit->log('Acceso', (string) $request->path, 'rechazar_solicitud', 'pendiente', "{$user->code} {$user->name} · {$reason}");
        });
    }

    private function pending(string $id, User $actor): array
    {
        $request = Str::isUuid($id) ? DB::table('iam_access_requests')->where('id', $id)->lockForUpdate()->first() : null;
        $user = $request === null ? null : User::query()->find($request->user_id);

        if ($request === null || $user === null) {
            throw ApiException::notFound('No encontramos esa solicitud de acceso.');
        }

        if ($request->status !== 'pendiente') {
            throw ApiException::conflict('ACCESS_REQUEST_RESOLVED', 'Esta solicitud ya fue respondida.');
        }

        if ($user->is($actor)) {
            throw ApiException::forbidden('ACCESS_REQUEST_OWN', 'No puedes responder tu propia solicitud: la revisa otro administrador.');
        }

        return [$request, $user];
    }

    private function close(object $request, User $user, string $status, ?string $note, User $actor): void
    {
        DB::table('iam_access_requests')->where('id', $request->id)->update(['status' => $status, 'resolution_note' => $note, 'resolved_by' => $actor->getKey(), 'resolved_at' => now()]);
        $this->notifications->record([
            'event_code' => "acceso.{$status}",
            'channel' => 'portal',
            'recipient_user_id' => $user->getKey(),
            'subject' => $status === 'atendida' ? 'Ya tienes acceso a la pantalla que pediste' : 'No se aprobó tu solicitud de acceso',
            'body_rendered' => implode(' · ', array_filter([(string) $request->path, $note])),
            'source_type' => 'Acceso',
            'source_id' => $request->id,
            'created_by' => $actor->getKey(),
        ]);
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, 300);
    }
}
