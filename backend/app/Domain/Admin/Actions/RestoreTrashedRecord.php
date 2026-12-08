<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Support\TrashCatalog;
use App\Domain\Admin\Support\TrashEntry;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RestoreTrashedRecord
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(string $table, string $id, User $actor): array
    {
        $entry = TrashCatalog::find($table);

        if (! $actor->can($entry->permission)) {
            throw ApiException::forbidden(null, "Para restaurar {$entry->module} necesitas el permiso de editarlos.", [TrashCatalog::PERMISSION, $entry->permission]);
        }

        return DB::transaction(function () use ($entry, $id, $actor): array {
            $row = $this->row($entry, $id);
            $this->ensureParents($entry, $row);
            $this->ensureUnique($entry, $row);
            $label = (string) DB::table("{$entry->table} as t")->where('t.id', $row->id)->selectRaw($entry->labelSql().' as label')->value('label');
            $key = (string) DB::table("{$entry->table} as t")->where('t.id', $row->id)->selectRaw($entry->keySql().' as k')->value('k');

            try {
                DB::table($entry->table)->where('id', $row->id)->update([
                    'deleted_at' => null,
                    'updated_by' => $actor->getKey(),
                    'updated_at' => now(),
                    ...($entry->versioned ? ['lock_version' => DB::raw('lock_version + 1')] : []),
                ]);
            } catch (QueryException $exception) {
                if (in_array($exception->getCode(), ['23505', '23P01'], true)) {
                    throw ApiException::conflict('TRASH_CONFLICT', "No se puede restaurar «{$label}»: choca con un registro vigente. Cambia o elimina el vigente y vuelve a intentarlo.");
                }

                throw $exception;
            }

            $this->audit->log($entry->module, $key ?: $label, 'restaurar', 'Borrado el '.Carbon::parse($row->deleted_at)->format('d/m/Y H:i'), 'Restaurado desde la papelera');

            return ['table' => $entry->table, 'id' => (string) $row->id, 'label' => $label];
        });
    }

    private function row(TrashEntry $entry, string $id): object
    {
        $row = Str::isUuid($id) ? DB::table($entry->table)->where('id', $id)->lockForUpdate()->first() : null;

        if ($row === null || $row->deleted_at === null) {
            throw ApiException::notFound('Ese registro no está en la papelera.');
        }

        return $row;
    }

    private function ensureParents(TrashEntry $entry, object $row): void
    {
        foreach ($entry->parents as $column => $parentTable) {
            if (empty($row->{$column})) {
                continue;
            }

            $parent = DB::table($parentTable)->where('id', $row->{$column})->first();

            if ($parent === null || $parent->deleted_at === null) {
                continue;
            }

            $parentEntry = TrashCatalog::entries()[$parentTable] ?? null;
            $parentLabel = $parentEntry === null ? (string) ($parent->name ?? $parent->code ?? '') : (string) DB::table("{$parentTable} as t")->where('t.id', $parent->id)->selectRaw($parentEntry->labelSql().' as label')->value('label');

            throw ApiException::conflict(
                'TRASH_PARENT_DELETED',
                $parentEntry === null
                    ? "No se puede restaurar: «{$parentLabel}», del que depende, está borrado y no se recupera desde la papelera."
                    : "Restaurar primero {$parentEntry->module}: «{$parentLabel}», del que depende, también está en la papelera.",
                ['parent' => ['table' => $parentTable, 'id' => (string) $parent->id, 'label' => $parentLabel, 'module' => $parentEntry?->module, 'restorable' => $parentEntry !== null]],
            );
        }
    }

    private function ensureUnique(TrashEntry $entry, object $row): void
    {
        foreach ($entry->uniqueColumns as $columns) {
            $values = array_map(fn (string $column): mixed => $row->{$column}, $columns);

            if (in_array(null, $values, true)) {
                continue;
            }

            $query = DB::table($entry->table)->whereNull('deleted_at')->where('id', '<>', $row->id);

            foreach ($columns as $index => $column) {
                $query->where($column, $values[$index]);
            }

            if ($query->exists()) {
                throw ApiException::conflict('TRASH_CONFLICT', 'No se puede restaurar: '.implode(' ', array_map('strval', $values)).' ya lo usa un registro vigente. Cámbialo en el vigente y vuelve a intentarlo.', ['columns' => $columns]);
            }
        }
    }
}
