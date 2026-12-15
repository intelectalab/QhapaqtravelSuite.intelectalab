<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Http\Controllers;

use App\Domain\Iam\Models\User;
use App\Domain\Quotes\Actions\ExternalOffers;
use App\Domain\Quotes\Support\ThirdPartyPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ExternalOfferController
{
    public function index(Request $request, string $id, ExternalOffers $offers): JsonResponse
    {
        return response()->json(['data' => $offers->overview($id, $this->user($request))]);
    }

    public function hold(Request $request, string $id, string $offerId, ExternalOffers $offers): JsonResponse
    {
        return response()->json(['data' => $offers->hold($id, $offerId, $this->user($request))]);
    }

    public function search(Request $request, string $id, ExternalOffers $offers): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:'.implode(',', array_keys(ExternalOffers::KINDS))],
            'origin' => ['nullable', 'required_if:kind,aereo', 'string', 'min:3', 'max:60'],
            'destination' => ['required', 'string', 'min:3', 'max:60'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'pax' => ['nullable', 'integer', 'between:1,500'],
            'rooms' => ['nullable', 'integer', 'between:1,9'],
        ], [
            'kind.*' => 'Elige qué buscar: aéreo, hotel, auto o seguro.',
            'origin.*' => 'Escribe la ciudad o el código de origen del vuelo.',
            'destination.*' => 'Escribe el destino.',
            'date_from.*' => 'La fecha de salida no es válida.',
            'date_to.*' => 'La fecha de regreso no es válida.',
            'pax.*' => 'Los pasajeros van de 1 a 500.',
            'rooms.*' => 'Las habitaciones van de 1 a 9.',
        ]);

        return response()->json(['data' => $offers->search($id, $data, $this->user($request))]);
    }

    public function store(Request $request, string $id, ExternalOffers $offers): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'in:'.implode(',', ExternalOffers::PROVIDERS)],
            'offer_ref' => ['required', 'string', 'max:1000'],
            'markup_pct' => ['nullable', 'numeric', 'between:0,'.ThirdPartyPricing::MAX_MARKUP],
        ], ['provider.*' => 'Falta el proveedor de la oferta.', 'offer_ref.*' => 'Falta la referencia de la oferta.', 'markup_pct.*' => 'El margen sobre la tarifa neta va de 0 a '.ThirdPartyPricing::MAX_MARKUP.' %.']);

        return response()->json(['data' => $offers->add($id, $data, $this->user($request))]);
    }

    public function destroy(Request $request, string $id, string $offerId, ExternalOffers $offers): Response
    {
        $offers->remove($id, $offerId, $this->user($request));

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
