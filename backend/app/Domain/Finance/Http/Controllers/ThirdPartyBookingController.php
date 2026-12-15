<?php

declare(strict_types=1);

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\ThirdPartyReconciliation;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ThirdPartyBookingController
{
    public function __construct(private readonly ThirdPartyReconciliation $reconciliation) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', 'in:'.implode(',', array_keys(ThirdPartyReconciliation::STATUSES))]], ['status.*' => 'Elige un estado de conciliación válido.']);

        return response()->json(['data' => $this->reconciliation->overview($data['status'] ?? null)]);
    }

    public function reconcile(Request $request): JsonResponse
    {
        $summary = $this->reconciliation->run($this->user($request));

        return response()->json(['data' => [...$this->reconciliation->overview(), 'summary' => $summary]]);
    }

    public function accept(Request $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            throw ApiException::notFound('La reserva con el proveedor no existe.');
        }

        return response()->json(['data' => $this->reconciliation->accept($id, $this->user($request))]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
