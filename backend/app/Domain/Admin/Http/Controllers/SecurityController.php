<?php

declare(strict_types=1);

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Actions\SaveMfaRoles;
use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\MfaPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SecurityController
{
    public function show(MfaPolicy $policy): JsonResponse
    {
        return response()->json(['data' => $policy->agencyOverview()]);
    }

    public function update(Request $request, SaveMfaRoles $save): JsonResponse
    {
        $data = $request->validate([
            'off' => ['required', 'boolean'],
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'max:60'],
            'lock_version' => ['nullable', 'integer', 'min:0'],
        ], [
            'off.*' => 'Indica si se pide el código de verificación.',
            'roles.*' => 'Elige roles de la lista.',
            'lock_version.*' => 'La versión de la configuración no es válida.',
        ]);
        $user = $request->user();
        assert($user instanceof User);

        return response()->json(['data' => $save->save((bool) $data['off'], array_values(array_map('strval', $data['roles'])), $user, isset($data['lock_version']) ? (int) $data['lock_version'] : null)]);
    }
}
