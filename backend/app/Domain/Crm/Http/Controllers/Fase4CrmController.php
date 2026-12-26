<?php

declare(strict_types=1);

namespace App\Domain\Crm\Http\Controllers;

use App\Domain\Crm\Actions\LeadInlineEdit;
use App\Domain\Crm\Support\LeadDirectory;
use App\Domain\Crm\Support\SavedViews;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class Fase4CrmController
{
    public function inline(Request $request, string $code, LeadInlineEdit $edit, LeadDirectory $directory): JsonResponse
    {
        $field = (string) $request->input('field');
        $data = $request->validate([
            'field' => ['required', 'string', 'in:'.implode(',', LeadInlineEdit::FIELDS)],
            'value' => match ($field) {
                'owner_id' => ['required', 'uuid'],
                'status' => ['required', 'string', 'in:nuevo,contactado,calificado'],
                'travel_date' => ['nullable', 'date_format:Y-m-d'],
                default => ['nullable', 'integer', 'between:0,999'],
            },
            'lock_version' => ['nullable', 'integer'],
        ], [
            'field.*' => 'Ese dato se edita desde el panel de la consulta.',
            'value.required' => $field === 'owner_id' ? 'Elige el asesor.' : 'Elige el estado.',
            'value.uuid' => 'Elige un asesor de la lista.',
            'value.in' => 'Ese estado se cambia con su propia acción.',
            'value.date_format' => 'Elige una fecha válida.',
            'value.integer' => 'Escribe un número de pasajeros entre 0 y 999.',
            'value.between' => 'Escribe un número de pasajeros entre 0 y 999.',
        ]);
        $version = $request->header('If-Match') ?? $data['lock_version'] ?? null;

        if ($version === null || ! is_numeric(trim((string) $version, '"W/'))) {
            throw ApiException::preconditionRequired('LOCK_REQUIRED', 'Falta la versión de la consulta. Recarga la página.');
        }

        $value = match ($data['field']) {
            'pax' => (int) ($data['value'] ?? 0),
            'travel_date' => $data['value'] ?? null,
            default => (string) $data['value'],
        };
        $result = $edit->apply($code, $data['field'], $value, (int) trim((string) $version, '"W/'), $this->user($request));

        return response()->json(['data' => $directory->find($this->user($request), $code), 'meta' => $result]);
    }

    public function views(Request $request, SavedViews $views): JsonResponse
    {
        $data = $request->validate(['list' => ['required', 'string', 'in:'.implode(',', array_keys(SavedViews::LISTS))]], ['list.*' => 'Elige consultas, oportunidades o actividades.']);

        return response()->json(['data' => $views->overview($data['list'], $this->user($request))]);
    }

    public function storeView(Request $request, SavedViews $views): JsonResponse
    {
        $data = $request->validate([
            'list' => ['required', 'string', 'in:'.implode(',', array_keys(SavedViews::LISTS))],
            'name' => ['required', 'string', 'max:60'],
            'scope' => ['sometimes', 'string', 'in:'.implode(',', array_keys(SavedViews::SCOPES))],
            'query' => ['sometimes', 'array'],
            'hidden_columns' => ['sometimes', 'array', 'max:30'],
            'hidden_columns.*' => ['string', 'max:40'],
            'make_default' => ['sometimes', 'boolean'],
        ], $this->messages());

        return response()->json(['data' => $views->create([...$data, 'make_default' => $request->boolean('make_default')], $this->user($request))], 201);
    }

    public function updateView(Request $request, string $id, SavedViews $views): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:60'],
            'scope' => ['sometimes', 'string', 'in:'.implode(',', array_keys(SavedViews::SCOPES))],
            'query' => ['sometimes', 'array'],
            'hidden_columns' => ['sometimes', 'array', 'max:30'],
            'hidden_columns.*' => ['string', 'max:40'],
            'lock_version' => ['required', 'integer'],
        ], $this->messages());
        $version = (int) $data['lock_version'];
        unset($data['lock_version']);

        return response()->json(['data' => $views->update($id, $data, $version, $this->user($request))]);
    }

    public function destroyView(Request $request, string $id, SavedViews $views): Response
    {
        $views->delete($id, $this->user($request));

        return response()->noContent();
    }

    public function defaultView(Request $request, SavedViews $views): JsonResponse
    {
        $data = $request->validate([
            'list' => ['required', 'string', 'in:'.implode(',', array_keys(SavedViews::LISTS))],
            'view' => ['nullable', 'string', 'max:60'],
        ], ['list.*' => 'Elige consultas, oportunidades o actividades.', 'view.*' => 'Elige una vista de la lista.']);

        return response()->json(['data' => ['list' => $data['list'], 'default' => $views->setDefault($data['list'], $data['view'] ?? null, $this->user($request))]]);
    }

    private function messages(): array
    {
        return [
            'list.*' => 'Elige consultas, oportunidades o actividades.',
            'name.required' => 'Ponle un nombre a la vista.',
            'name.*' => 'Ponle a la vista un nombre de hasta 60 caracteres.',
            'scope.*' => 'Elige si la vista es solo tuya o del equipo.',
            'query.*' => 'Los filtros de la vista no son válidos.',
            'hidden_columns.*' => 'Elige las columnas de la lista.',
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
