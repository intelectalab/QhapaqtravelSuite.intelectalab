<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\EnterTenant;
use App\Domain\Platform\Http\Requests\TenantStatusRequest;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\SupportAccess;
use App\Domain\Platform\Support\SupportSessions;
use App\Domain\Platform\Support\TenantDirectory;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SupportSessionController
{
    public function store(string $id, TenantStatusRequest $request, EnterTenant $enter, TenantDirectory $directory): JsonResponse
    {
        $tenant = $directory->locate($id) ?? throw ApiException::notFound('La agencia no existe.');
        $actor = $request->user('sanctum');
        assert($actor instanceof PlatformUser);

        return response()->json(['data' => $enter($tenant, (string) $request->validated('reason'), $actor)], 201);
    }

    public function destroy(Request $request, SupportSessions $sessions): JsonResponse
    {
        $token = SupportAccess::token($request->user()) ?? throw ApiException::notFound('Esta sesión no es de soporte.');

        return response()->json(['data' => ['tenant_code' => $sessions->close($token)]]);
    }
}
