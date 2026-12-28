<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Admin\Support\PgArray;
use App\Domain\Iam\Models\User;
use Illuminate\Support\Facades\DB;

final class AccessRequestDirectory
{
    public const STATUS = ['pendiente' => 'Por atender', 'atendida' => 'Atendida', 'rechazada' => 'Rechazada'];

    private const LIMIT = 300;

    public function __construct(private readonly AccessMap $access) {}

    public function list(): array
    {
        $rows = DB::table('iam_access_requests as q')
            ->join('iam_users as u', 'u.id', '=', 'q.user_id')
            ->leftJoin('iam_users as r', 'r.id', '=', 'q.resolved_by')
            ->orderByRaw("case q.status when 'pendiente' then 0 else 1 end")
            ->orderByDesc('q.created_at')
            ->limit(self::LIMIT)
            ->get(['q.id', 'q.path', 'q.required_permissions', 'q.status', 'q.created_at', 'q.resolved_at', 'q.resolution_note', 'q.user_id', 'u.code as user_code', 'u.name as user_name', 'u.email as user_email', 'u.status as user_status', 'r.name as resolver']);
        $pending = $rows->where('status', 'pendiente');
        $users = User::query()->whereIn('id', $pending->pluck('user_id')->unique()->all())->get()->keyBy(fn (User $user): string => (string) $user->getKey());
        $roles = $pending->isEmpty() ? [] : $this->access->matrix()['roles'];

        return $rows->map(fn (object $row): array => $this->row($row, $users->get((string) $row->user_id), $roles))->values()->all();
    }

    private function row(object $row, ?User $user, array $roles): array
    {
        $current = $user?->primaryRole();
        $open = $row->status === 'pendiente' && $user !== null;

        return [
            'id' => $row->id,
            'path' => $row->path,
            'permissions' => PgArray::parse($row->required_permissions),
            'status' => $row->status,
            'status_label' => self::STATUS[$row->status] ?? $row->status,
            'requested_at' => $row->created_at,
            'resolved_at' => $row->resolved_at,
            'resolved_by' => $row->resolver,
            'note' => $row->resolution_note,
            'user' => ['code' => $row->user_code, 'name' => $row->user_name, 'email' => $row->user_email, 'active' => $row->user_status === 'activo', 'role' => $current?->display_name],
            'has_access' => $open && $this->access->allows($user, (string) $row->path),
            'roles' => $open ? $this->options($roles, (string) $row->path, $current?->name) : [],
        ];
    }

    public function opens(string $role, string $path): bool
    {
        return in_array($role, array_column($this->options($this->access->matrix()['roles'], $path, null), 'code'), true);
    }

    private function options(array $roles, string $path, ?string $current): array
    {
        $screen = $this->access->screenOf($path);

        return collect($roles)
            ->filter(fn (array $role): bool => $role['experience'] === 'backoffice' && $role['role'] !== $current && $screen !== null && ($role['screens'][$screen] ?? false))
            ->sortBy('allowed')
            ->map(fn (array $role): array => ['code' => $role['role'], 'name' => $role['name'], 'screens' => $role['allowed']])
            ->values()->all();
    }
}
