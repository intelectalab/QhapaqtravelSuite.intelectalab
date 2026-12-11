<?php

declare(strict_types=1);

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Actions\SaveAgencyLockout;
use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\LockoutPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AgencyLockoutController
{
    public function show(LockoutPolicy $policy): JsonResponse
    {
        return response()->json(['data' => $policy->agencyOverview()]);
    }

    public function update(Request $request, SaveAgencyLockout $save): JsonResponse
    {
        $data = $request->validate([
            'attempts' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ], [
            'attempts.*' => 'Indica cuántos intentos fallidos se permiten.',
            'minutes.*' => 'Indica cuántos minutos dura el bloqueo.',
        ]);
        $user = $request->user();
        assert($user instanceof User);

        return response()->json(['data' => $save->save(isset($data['attempts']) ? (int) $data['attempts'] : null, isset($data['minutes']) ? (int) $data['minutes'] : null, $user)]);
    }
}
