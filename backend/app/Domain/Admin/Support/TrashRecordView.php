<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TrashRecordView
{
    private const HIDDEN = ['id', 'tenant_id', 'deleted_at', 'lock_version', 'created_by', 'updated_by', 'search_vector', 'search_text'];

    private const SECRET = '/(password|secret|token|hash|encrypted|credential|api_key|private)/';

    private const LABELS = [
        'code' => 'Código',
        'ref' => 'Referencia',
        'name' => 'Nombre',
        'full_name' => 'Nombre completo',
        'legal_name' => 'Razón social',
        'title' => 'Título',
        'slug' => 'Dirección web',
        'status' => 'Estado',
        'kind' => 'Tipo',
        'type' => 'Tipo',
        'description' => 'Descripción',
        'notes' => 'Notas',
        'email' => 'Correo',
        'phone' => 'Teléfono',
        'doc_type' => 'Tipo de documento',
        'doc_number' => 'Número de documento',
        'country' => 'País',
        'city' => 'Ciudad',
        'address' => 'Dirección',
        'currency' => 'Moneda',
        'price' => 'Precio',
        'amount' => 'Monto',
        'url' => 'Dirección',
        'plate' => 'Placa',
        'vehicle_type' => 'Tipo de vehículo',
        'capacity' => 'Capacidad',
        'starts_on' => 'Desde',
        'ends_on' => 'Hasta',
        'valid_from' => 'Vigente desde',
        'valid_to' => 'Vigente hasta',
        'is_active' => 'Activo',
        'active' => 'Activo',
        'request_type' => 'Tipo de solicitud',
        'level' => 'Nivel',
        'min_amount_pen' => 'Monto mínimo en soles',
        'promo_code' => 'Código de promoción',
        'created_at' => 'Creado',
        'updated_at' => 'Última edición',
    ];

    public function show(string $table, string $id, User $viewer): array
    {
        $entry = TrashCatalog::find($table);
        $row = Str::isUuid($id) ? DB::table("{$table} as t")->where('t.id', $id)->whereNotNull('t.deleted_at')->selectRaw('t.*, '.$entry->labelSql().' as trash_label')->first() : null;

        if ($row === null) {
            throw ApiException::notFound('Ese registro no está en la papelera.');
        }

        $values = (array) $row;
        $label = (string) $values['trash_label'];
        unset($values['trash_label']);
        $deletedBy = isset($values['updated_by']) ? DB::table('iam_users')->where('id', $values['updated_by'])->value('name') : null;

        return [
            'table' => $table,
            'id' => $id,
            'module' => $entry->module,
            'label' => $label,
            'deleted_at' => Carbon::parse((string) $values['deleted_at'])->toIso8601String(),
            'deleted_by' => $deletedBy,
            'can_restore' => $viewer->can($entry->permission),
            'fields' => $this->fields($entry, $values),
        ];
    }

    private function fields(TrashEntry $entry, array $values): array
    {
        $fields = [];

        foreach ($values as $column => $value) {
            if ($value === null || $value === '' || in_array($column, self::HIDDEN, true) || preg_match(self::SECRET, $column) === 1) {
                continue;
            }

            if (str_ends_with($column, '_id')) {
                $parent = $this->parent($entry, $column, (string) $value);

                if ($parent !== null) {
                    $fields[] = $parent;
                }

                continue;
            }

            $fields[] = ['key' => $column, 'label' => self::LABELS[$column] ?? Str::ucfirst(str_replace('_', ' ', $column)), ...$this->value($value)];
        }

        return $fields;
    }

    private function parent(TrashEntry $entry, string $column, string $id): ?array
    {
        $table = $entry->parents[$column] ?? null;
        $parent = $table !== null ? (TrashCatalog::entries()[$table] ?? null) : null;

        if ($parent === null || ! Str::isUuid($id)) {
            return null;
        }

        $row = DB::table("{$table} as t")->where('t.id', $id)->selectRaw($parent->labelSql().' as label, t.deleted_at')->first();

        return $row === null ? null : ['key' => $column, 'label' => $parent->module, 'kind' => 'text', 'value' => (string) $row->label.($row->deleted_at !== null ? ' (también en la papelera)' : '')];
    }

    private function value(mixed $value): array
    {
        if (is_bool($value)) {
            return ['kind' => 'text', 'value' => $value ? 'Sí' : 'No'];
        }

        $text = (string) $value;

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1) {
            return ['kind' => 'date', 'value' => $text];
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $text) === 1) {
            return ['kind' => 'datetime', 'value' => Carbon::parse($text)->toIso8601String()];
        }

        if (str_starts_with($text, '{') || str_starts_with($text, '[')) {
            $decoded = json_decode($text, true);

            if (is_array($decoded)) {
                $flat = array_is_list($decoded) && array_filter($decoded, 'is_scalar') === $decoded ? implode(', ', array_map('strval', $decoded)) : (string) json_encode($decoded, JSON_UNESCAPED_UNICODE);

                return ['kind' => 'text', 'value' => Str::limit($flat, 300)];
            }
        }

        return ['kind' => 'text', 'value' => Str::limit($text, 600)];
    }
}
