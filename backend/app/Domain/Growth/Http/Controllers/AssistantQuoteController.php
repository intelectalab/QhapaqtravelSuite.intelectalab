<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Assistant\AssistantQuote;
use App\Domain\Growth\Shared\GrowthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssistantQuoteController
{
    public function __construct(private readonly AssistantQuote $quotes) {}

    public function preview(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->quotes->preview($id, $this->validated($request), GrowthRules::actor($request))]);
    }

    public function store(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->quotes->create($id, $this->validated($request), GrowthRules::actor($request))], 201);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'client_code' => ['required', 'string', 'max:30'],
            'opportunity_code' => ['nullable', 'string', 'max:30'],
            'title' => ['nullable', 'string', 'max:200'],
            'travel_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'pax' => ['required', 'integer', 'min:1', 'max:99'],
            'currency' => ['required', 'in:PEN,USD'],
        ], [
            'client_code.*' => 'Elige el cliente de la cotización.',
            'travel_from.after_or_equal' => 'La fecha de inicio no puede ser pasada.',
            'travel_from.*' => 'Indica la fecha de inicio del viaje.',
            'pax.*' => 'Indica de 1 a 99 pasajeros.',
            'currency.*' => 'Elige soles o dólares.',
        ]);
    }
}
