<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SavedViews
{
    public const LISTS = ['leads' => 'Consultas', 'opportunities' => 'Oportunidades', 'activities' => 'Actividades'];

    public const SCOPES = ['private' => 'Solo para mí', 'team' => 'Compartida con el equipo'];

    public const FACTORY_PREFIX = 'fabrica:';

    public const ME = '__me';

    public const SHARE_PERMISSION = 'crm.records.reassign';

    public const FACTORY = [
        'leads' => [
            'mis-sin-contacto' => ['name' => 'Mis consultas sin primer contacto', 'query' => ['filters' => ['owner' => self::ME, 'status' => 'nuevo'], 'sortId' => 'received', 'sortDir' => 'asc']],
            'hoy' => ['name' => 'Consultas que entraron hoy', 'query' => ['metric' => 'today', 'sortId' => 'received', 'sortDir' => 'desc']],
            'mayor-intencion' => ['name' => 'Mayor intención de compra', 'query' => ['filters' => ['open' => 'abierto'], 'sortId' => 'intent', 'sortDir' => 'desc']],
            'sin-clasificar' => ['name' => 'Consultas sin clasificar', 'query' => ['metric' => 'unclassified']],
        ],
        'opportunities' => [
            'cierran-semana' => ['name' => 'Oportunidades que cierran esta semana', 'query' => ['filters' => ['situation' => 'abierta', 'closing' => 'semana'], 'sortId' => 'close', 'sortDir' => 'asc']],
            'mis-abiertas' => ['name' => 'Mis oportunidades abiertas', 'query' => ['filters' => ['situation' => 'abierta', 'owner' => self::ME], 'sortId' => 'weighted', 'sortDir' => 'desc']],
        ],
        'activities' => [
            'mis-vencidas' => ['name' => 'Mis actividades vencidas', 'query' => ['filters' => ['owner' => self::ME, 'bucket' => 'overdue']]],
            'mis-hoy' => ['name' => 'Mis actividades de hoy', 'query' => ['filters' => ['owner' => self::ME, 'bucket' => 'today']]],
        ],
    ];

    public const MAX_PER_USER = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    public function overview(string $list, User $viewer): array
    {
        $this->assertList($list);
        $rows = DB::table('crm_saved_views as v')->leftJoin('iam_users as u', 'u.id', '=', 'v.owner_id')
            ->where('v.list', $list)
            ->where(fn ($query) => $query->where('v.scope', 'team')->orWhere('v.owner_id', $viewer->getKey()))
            ->orderByRaw("case when v.scope = 'team' then 0 else 1 end")->orderBy('v.name')
            ->get(['v.*', 'u.name as owner_name']);
        $default = DB::table('crm_saved_view_defaults')->where('user_id', $viewer->getKey())->where('list', $list)->value('view_key');
        $views = [...$this->factory($list), ...$rows->map(fn (object $row): array => $this->present($row, $viewer))->all()];

        return [
            'list' => $list,
            'default' => collect($views)->contains('key', $default) ? $default : null,
            'views' => $views,
            'can' => ['share' => $viewer->can(self::SHARE_PERMISSION)],
        ];
    }

    public function create(array $data, User $actor): array
    {
        $this->assertList($data['list']);
        $scope = $data['scope'] ?? 'private';
        $this->assertScope($scope, $actor);

        if (DB::table('crm_saved_views')->where('list', $data['list'])->where('owner_id', $actor->getKey())->count() >= self::MAX_PER_USER) {
            throw ApiException::unprocessable('CRM-VIEW-LIMIT', 'Llegaste al máximo de '.self::MAX_PER_USER.' vistas en esta lista. Borra alguna que ya no uses.');
        }

        $name = trim((string) $data['name']);
        $this->assertName($data['list'], $name, $scope, $actor, null);
        $id = (string) Str::uuid7();
        DB::table('crm_saved_views')->insert([
            'id' => $id,
            'list' => $data['list'],
            'name' => $name,
            'scope' => $scope,
            'owner_id' => $actor->getKey(),
            'query' => json_encode(self::query($data['query'] ?? []), JSON_UNESCAPED_UNICODE),
            'hidden_columns' => json_encode(self::columns($data['hidden_columns'] ?? [])),
        ]);
        $this->audit->log('Vista guardada', $id, 'crear', after: self::LISTS[$data['list']].' · '.$name.' · '.self::SCOPES[$scope]);

        if ($data['make_default'] ?? false) {
            $this->setDefault($data['list'], $id, $actor);
        }

        return $this->present($this->row($id), $actor);
    }

    public function update(string $id, array $data, int $version, User $actor): array
    {
        $view = $this->editable($id, $actor);

        if ((int) $view->lock_version !== $version) {
            throw ApiException::conflict('VERSION_CONFLICT', 'Alguien cambió esta vista mientras la editabas. Recarga para ver la última versión.');
        }

        $scope = $data['scope'] ?? $view->scope;

        if ($scope !== $view->scope) {
            $this->assertScope($scope, $actor);
        }

        $name = array_key_exists('name', $data) ? trim((string) $data['name']) : $view->name;
        $this->assertName($view->list, $name, $scope, $actor, $view->id);
        $values = [
            'name' => $name,
            'scope' => $scope,
            'query' => array_key_exists('query', $data) ? json_encode(self::query($data['query'] ?? []), JSON_UNESCAPED_UNICODE) : $view->query,
            'hidden_columns' => array_key_exists('hidden_columns', $data) ? json_encode(self::columns($data['hidden_columns'] ?? [])) : $view->hidden_columns,
            'lock_version' => $version + 1,
            'updated_at' => now(),
        ];
        DB::table('crm_saved_views')->where('id', $view->id)->where('lock_version', $version)->update($values);

        if ($scope === 'private' && $view->scope === 'team') {
            DB::table('crm_saved_view_defaults')->where('view_key', $view->id)->where('user_id', '!=', $view->owner_id)->delete();
        }

        $this->audit->log('Vista guardada', $view->id, 'editar', $view->name.' · '.self::SCOPES[$view->scope], $name.' · '.self::SCOPES[$scope]);

        return $this->present($this->row($view->id), $actor);
    }

    public function delete(string $id, User $actor): void
    {
        $view = $this->editable($id, $actor);
        DB::transaction(function () use ($view): void {
            DB::table('crm_saved_view_defaults')->where('view_key', $view->id)->delete();
            DB::table('crm_saved_views')->where('id', $view->id)->delete();
        });
        $this->audit->log('Vista guardada', $view->id, 'eliminar', $view->name.' · '.self::SCOPES[$view->scope]);
    }

    public function setDefault(string $list, ?string $key, User $actor): ?string
    {
        $this->assertList($list);

        if ($key === null) {
            DB::table('crm_saved_view_defaults')->where('user_id', $actor->getKey())->where('list', $list)->delete();

            return null;
        }

        $visible = collect($this->overview($list, $actor)['views'])->firstWhere('key', $key) ?? throw ApiException::unprocessable('CRM-VIEW', 'Elige una vista de la lista.');
        DB::table('crm_saved_view_defaults')->updateOrInsert(
            ['user_id' => $actor->getKey(), 'list' => $list],
            ['view_key' => $key, 'updated_at' => now()],
        );
        $this->audit->log('Vista guardada', $key, 'predeterminar', after: self::LISTS[$list].' · '.$visible['name']);

        return $key;
    }

    public static function query(array $query): array
    {
        $filters = collect(is_array($query['filters'] ?? null) ? $query['filters'] : [])
            ->filter(fn (mixed $value, mixed $key): bool => is_string($key) && is_scalar($value) && trim((string) $value) !== '')
            ->map(fn (mixed $value): string => Str::limit(trim((string) $value), 80, ''))->take(12)->all();

        return array_filter([
            'search' => Str::limit(trim((string) ($query['search'] ?? '')), 100, ''),
            'metric' => Str::limit(trim((string) ($query['metric'] ?? '')), 40, ''),
            'filters' => $filters,
            'sortId' => Str::limit(trim((string) ($query['sortId'] ?? '')), 40, ''),
            'sortDir' => in_array($query['sortDir'] ?? null, ['asc', 'desc'], true) ? $query['sortDir'] : '',
        ], fn (mixed $value): bool => $value !== '' && $value !== []);
    }

    private static function columns(mixed $columns): array
    {
        return collect(is_array($columns) ? $columns : [])->filter(fn (mixed $column): bool => is_string($column) && preg_match('/^[a-z0-9_-]{1,40}$/', $column) === 1)->unique()->take(30)->values()->all();
    }

    private function factory(string $list): array
    {
        return collect(self::FACTORY[$list])->map(fn (array $view, string $key): array => [
            'key' => self::FACTORY_PREFIX.$key,
            'id' => null,
            'name' => $view['name'],
            'scope' => 'factory',
            'query' => self::query($view['query']),
            'hidden_columns' => [],
            'owner' => null,
            'mine' => false,
            'can_edit' => false,
            'lock_version' => 0,
        ])->values()->all();
    }

    private function present(object $row, User $viewer): array
    {
        $mine = $row->owner_id === $viewer->getKey();

        return [
            'key' => (string) $row->id,
            'id' => (string) $row->id,
            'name' => $row->name,
            'scope' => $row->scope,
            'query' => (array) json_decode((string) $row->query, true),
            'hidden_columns' => (array) json_decode((string) $row->hidden_columns, true),
            'owner' => ['id' => $row->owner_id, 'name' => $row->owner_name ?? null],
            'mine' => $mine,
            'can_edit' => $mine || ($row->scope === 'team' && $viewer->can(self::SHARE_PERMISSION)),
            'lock_version' => (int) $row->lock_version,
        ];
    }

    private function row(string $id): object
    {
        return DB::table('crm_saved_views as v')->leftJoin('iam_users as u', 'u.id', '=', 'v.owner_id')->where('v.id', $id)->first(['v.*', 'u.name as owner_name'])
            ?? throw ApiException::notFound('La vista no existe.');
    }

    private function editable(string $id, User $actor): object
    {
        if (! Str::isUuid($id)) {
            throw ApiException::notFound('La vista no existe.');
        }

        $view = DB::table('crm_saved_views')->where('id', $id)->first() ?? throw ApiException::notFound('La vista no existe.');

        if ($view->owner_id === $actor->getKey()) {
            return $view;
        }

        if ($view->scope !== 'team') {
            throw ApiException::notFound('La vista no existe.');
        }

        if (! $actor->can(self::SHARE_PERMISSION)) {
            throw ApiException::forbidden('CRM-VIEW-SHARE', 'Solo quien la creó o la gerencia pueden cambiar una vista compartida.', [self::SHARE_PERMISSION]);
        }

        return $view;
    }

    private function assertList(string $list): void
    {
        if (! array_key_exists($list, self::LISTS)) {
            throw ApiException::unprocessable('CRM-VIEW', 'Elige consultas, oportunidades o actividades.');
        }
    }

    private function assertScope(string $scope, User $actor): void
    {
        if (! array_key_exists($scope, self::SCOPES)) {
            throw ApiException::unprocessable('CRM-VIEW', 'Elige si la vista es solo tuya o del equipo.');
        }

        if ($scope === 'team' && ! $actor->can(self::SHARE_PERMISSION)) {
            throw ApiException::forbidden('CRM-VIEW-SHARE', 'Solo la gerencia comparte vistas con el equipo. Guárdala solo para ti.', [self::SHARE_PERMISSION]);
        }
    }

    private function assertName(string $list, string $name, string $scope, User $actor, ?string $except): void
    {
        if ($name === '' || mb_strlen($name) > 60) {
            throw ApiException::unprocessable('CRM-VIEW', 'Ponle a la vista un nombre de hasta 60 caracteres.');
        }

        $taken = DB::table('crm_saved_views')->where('list', $list)->where('scope', $scope)->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($scope === 'private', fn ($query) => $query->where('owner_id', $actor->getKey()))
            ->when($except !== null, fn ($query) => $query->where('id', '!=', $except))->exists();
        $factory = collect(self::FACTORY[$list])->contains(fn (array $view): bool => mb_strtolower($view['name']) === mb_strtolower($name));

        if ($taken || $factory) {
            throw ApiException::conflict('CRM-VIEW-NAME', $scope === 'team' ? 'El equipo ya tiene una vista con ese nombre.' : 'Ya tienes una vista con ese nombre.');
        }
    }
}
