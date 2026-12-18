<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Iam\Http\Requests\EmailChangeRequest;
use App\Domain\Platform\Actions\ChangeAdminEmail;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\TenantDirectory;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TenantAdminController
{
    public function changeEmail(string $id, string $code, EmailChangeRequest $request, ChangeAdminEmail $change, TenantDirectory $directory): JsonResponse
    {
        $tenant = $directory->locate($id) ?? throw ApiException::notFound('La agencia no existe.');
        $sent = $change($tenant, $code, (string) $request->validated('email'), (string) $request->validated('reason'), $this->actor($request));

        return response()->json(['data' => $directory->find($tenant->code), 'meta' => ['sent' => $sent]]);
    }

    private function actor(Request $request): PlatformUser
    {
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return $user;
    }
}
