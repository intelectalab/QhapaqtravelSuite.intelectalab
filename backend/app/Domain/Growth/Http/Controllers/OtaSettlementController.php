<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Ota\Settlement\OtaSettlements;
use App\Domain\Growth\Shared\GrowthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

final class OtaSettlementController
{
    private const MESSAGES = [
        'connection.*' => 'Elige la conexión con la OTA.',
        'file.*' => 'Sube la liquidación en CSV, TXT o XLSX (hasta 4 MB).',
        'currency.*' => 'La moneda va en código de tres letras, por ejemplo USD.',
        'period_from.*' => 'Indica desde qué fecha de viaje liquida la OTA.',
        'period_to.*' => 'El periodo termina en una fecha igual o posterior al inicio.',
        'payout_ref.*' => 'La referencia del pago admite hasta 120 caracteres.',
        'payout_date.*' => 'Indica la fecha del pago.',
        'declared_total.*' => 'El total declarado va de 0 a 99 999 999.',
        'resolution.*' => 'Elige cómo se resuelve la diferencia.',
        'note.*' => 'Explica en 5 a 500 caracteres por qué se cierra así.',
    ];

    public function __construct(private readonly OtaSettlements $settlements) {}

    public function overview(): JsonResponse
    {
        return response()->json(['data' => $this->settlements->overview()]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->settlements->settlements($request));
    }

    public function differences(Request $request): JsonResponse
    {
        return response()->json($this->settlements->differences($request));
    }

    public function show(string $code): JsonResponse
    {
        return response()->json(['data' => $this->settlements->find($code)]);
    }

    public function lines(Request $request, string $code): JsonResponse
    {
        return response()->json($this->settlements->lines($request, $code));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'connection' => ['required', 'string', 'max:30'],
            'file' => ['required', 'file', 'max:4096', 'extensions:csv,txt,xlsx'],
            'currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'period_from' => ['nullable', 'date_format:Y-m-d'],
            'period_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'payout_ref' => ['nullable', 'string', 'max:120'],
            'payout_date' => ['nullable', 'date_format:Y-m-d'],
            'declared_total' => ['nullable', 'numeric', 'between:0,99999999'],
        ], self::MESSAGES);
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        return response()->json(['data' => $this->settlements->import($data, $file, GrowthRules::actor($request))], 201);
    }

    public function update(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'payout_ref' => ['sometimes', 'nullable', 'string', 'max:120'],
            'payout_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'declared_total' => ['sometimes', 'nullable', 'numeric', 'between:0,99999999'],
        ], self::MESSAGES);

        return response()->json(['data' => $this->settlements->update($code, $data, GrowthRules::actor($request))]);
    }

    public function rematch(Request $request, string $code): JsonResponse
    {
        return response()->json(['data' => $this->settlements->rematch($code, GrowthRules::actor($request))]);
    }

    public function resolve(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'resolution' => ['required', Rule::in(OtaSettlements::MANUAL_RESOLUTIONS)],
            'note' => ['required', 'string', 'min:5', 'max:500'],
        ], self::MESSAGES);

        return response()->json(['data' => $this->settlements->resolve($id, $data, GrowthRules::actor($request))]);
    }

    public function destroy(Request $request, string $code): JsonResponse
    {
        $this->settlements->delete($code, GrowthRules::actor($request));

        return response()->json(null, 204);
    }
}
