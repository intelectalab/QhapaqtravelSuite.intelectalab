<?php

declare(strict_types=1);

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Iam\Models\User;
use App\Domain\Mobile\Support\OperatorResource;
use App\Domain\Operations\Actions\OfflineCheckinScans;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OfflineScanController
{
    public function manifest(Request $request, OfflineCheckinScans $scans): JsonResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        return response()->json(['data' => $scans->manifest(OperatorResource::of($user))]);
    }
}
