<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Http\CursorPage;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class TrashDirectory
{
    public function page(Request $request, User $viewer): array
    {
        $filters = CursorPage::filters($request);
        $entries = $this->entries($filters['module'] ?? null);
        $query = DB::query()->fromSub($this->union($entries), 'x')
            ->leftJoin('iam_users as u', 'u.id', '=', 'x.deleted_by')
            ->select(['x.*', 'u.name as deleted_by_name'])
            ->when($filters['user'] ?? null, fn (Builder $q, string $user) => $q->where('u.code', $user))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('x.deleted_at', '>=', $this->date($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('x.deleted_at', '<=', $this->date($to)->endOfDay()));

        $meta = CursorPage::isFirst($request) ? ['modules' => $this->modules(), 'users' => $this->users()] : [];

        return CursorPage::respond($request, $query, ['deleted_at' => 'x.deleted_at', 'module' => 'x.module'], '-deleted_at', fn (object $row): array => [
            'table' => $row->table_name,
            'id' => (string) $row->id,
            'module' => $row->module,
            'label' => (string) $row->label,
            'deleted_by' => $row->deleted_by_name,
            'deleted_at' => Carbon::parse($row->deleted_at)->toIso8601String(),
            'can_restore' => $viewer->can(TrashCatalog::entries()[$row->table_name]->permission),
        ], $meta);
    }

    private function entries(?string $module): array
    {
        $all = TrashCatalog::entries();

        if ($module === null) {
            return array_values($all);
        }

        return [$all[$module] ?? throw ApiException::unprocessable('TRASH_UNKNOWN_TABLE', 'Ese módulo no tiene papelera.')];
    }

    private function union(array $entries): Builder
    {
        $queries = array_map(fn (TrashEntry $entry): Builder => DB::table("{$entry->table} as t")
            ->whereNotNull('t.deleted_at')
            ->selectRaw('? as table_name, ? as module, t.id, '.$entry->labelSql().' as label, t.updated_by as deleted_by, t.deleted_at', [$entry->table, $entry->module]), $entries);

        $union = array_shift($queries);

        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return $union;
    }

    private function modules(): array
    {
        return array_values(array_map(fn (TrashEntry $entry): array => ['value' => $entry->table, 'label' => $entry->module], TrashCatalog::entries()));
    }

    private function users(): array
    {
        return DB::table('iam_users')->whereNull('deleted_at')->orderBy('name')->get(['code', 'name'])
            ->map(fn (object $user): array => ['value' => $user->code, 'label' => $user->name])->all();
    }

    private function date(string $value): Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $value) ?: throw new \InvalidArgumentException;
        } catch (\Throwable) {
            throw ApiException::unprocessable('TRASH_DATE_INVALID', 'Escribe la fecha como AAAA-MM-DD.');
        }
    }
}
