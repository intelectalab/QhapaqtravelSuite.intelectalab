<?php

declare(strict_types=1);

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\PaymentMethodCatalog;
use App\Domain\Finance\Http\Controllers\Concerns\ResolvesActor;
use App\Domain\Finance\Http\Requests\PaymentMethodStoreRequest;
use App\Domain\Finance\Http\Requests\PaymentMethodUpdateRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PaymentMethodController
{
    use ResolvesActor;

    public function index(Request $request, PaymentMethodCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->list($this->actor($request))]);
    }

    public function store(PaymentMethodStoreRequest $request, PaymentMethodCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => ['code' => $catalog->create($request->validated(), $this->actor($request))]], 201);
    }

    public function update(PaymentMethodUpdateRequest $request, string $code, PaymentMethodCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => ['code' => $catalog->update($code, $request->validated(), $this->actor($request))]]);
    }

    public function destroy(string $code, PaymentMethodCatalog $catalog): Response
    {
        $catalog->delete($code);

        return response()->noContent();
    }
}
