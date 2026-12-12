<?php

declare(strict_types=1);

namespace App\Domain\Operations\Http\Controllers;

use App\Domain\Iam\Models\User;
use App\Domain\Operations\Actions\SharedDepartureWorkflow;
use App\Domain\Operations\Support\OpsNotices;
use App\Domain\Operations\Support\ResourceDirectory;
use App\Domain\Operations\Support\SharedDepartureDirectory;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Http\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

final class SharedDepartureController
{
    private const RESOURCE_RULES = [
        'guide_id' => ['nullable', 'uuid'],
        'driver_id' => ['nullable', 'uuid'],
        'vehicle_id' => ['nullable', 'uuid'],
    ];

    public function __construct(private readonly SharedDepartureDirectory $directory, private readonly SharedDepartureWorkflow $workflow) {}

    public function index(Request $request): JsonResponse
    {
        $list = $this->directory->list($this->user($request));

        return response()->json(CursorPage::respondItems($request, $list['items']->all(), Arr::except($list, 'items')));
    }

    public function show(Request $request, string $code): JsonResponse
    {
        return response()->json(['data' => $this->directory->find($this->user($request), $code) ?? throw ApiException::notFound('La salida compartida no existe.')]);
    }

    public function preview(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(self::RESOURCE_RULES, ['*.uuid' => 'Elige un recurso de la lista.']);

        return response()->json(['data' => $this->workflow->preview($code, $data)]);
    }

    public function assign(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            ...self::RESOURCE_RULES,
            'ack_warnings' => ['nullable', 'boolean'],
            'notify' => ['nullable', 'array'],
            'notify.*' => ['string', 'in:'.implode(',', OpsNotices::CHANNELS)],
        ], ['*.uuid' => 'Elige un recurso de la lista.', 'notify.*' => 'Elige cómo avisar al equipo.']);

        return response()->json(['data' => $this->workflow->assign($code, $data, $this->user($request))]);
    }

    public function release(Request $request, string $code): JsonResponse
    {
        $this->workflow->release($code, $this->user($request));

        return response()->json(['data' => ['code' => $code]]);
    }

    public function confirm(Request $request, string $code): JsonResponse
    {
        return response()->json(['data' => ['code' => $code, 'confirmed' => $this->workflow->confirm($code, $this->user($request))]]);
    }

    public function update(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'meeting_point' => ['sometimes', 'nullable', 'string', 'max:200'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'min_pax' => ['sometimes', 'required', 'integer', 'between:1,200'],
            'language' => ['sometimes', 'nullable', Rule::in(array_keys(ResourceDirectory::LANGUAGES))],
            'shared_cost' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999.99', 'decimal:0,2'],
            'cost_currency' => ['sometimes', 'required', 'in:PEN,USD'],
            'status' => ['sometimes', 'required', 'in:abierta,cerrada'],
        ], [
            'meeting_point.*' => 'El punto de encuentro admite hasta 200 caracteres.',
            'notes.*' => 'Las notas admiten hasta 2000 caracteres.',
            'min_pax.*' => 'El mínimo de pasajeros va de 1 a 200.',
            'language.*' => 'Elige un idioma de la lista.',
            'shared_cost.*' => 'El costo compartido es un monto desde 0 con hasta dos decimales.',
            'cost_currency.*' => 'Elige soles o dólares.',
            'status.*' => 'Elige si la salida sigue abierta o se cierra a nuevas reservas.',
        ]);
        $this->workflow->update($code, $data, $this->user($request));

        return response()->json(['data' => ['code' => $code]]);
    }

    public function split(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['assignment_ids' => ['required', 'array', 'min:1'], 'assignment_ids.*' => ['uuid']], ['assignment_ids.*' => 'Elige las reservas que pasan a la nueva salida.']);

        return response()->json(['data' => ['code' => $this->workflow->split($code, $data['assignment_ids'], $this->user($request))]], 201);
    }

    public function move(Request $request, string $assignment): JsonResponse
    {
        $data = $request->validate(['departure' => ['present', 'nullable', 'string', 'max:30'], 'ack_warnings' => ['nullable', 'boolean']], ['departure.*' => 'Elige la salida o déjalo como privado.']);

        return response()->json(['data' => $this->workflow->move($assignment, $data['departure'], (bool) ($data['ack_warnings'] ?? false), $this->user($request))]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
