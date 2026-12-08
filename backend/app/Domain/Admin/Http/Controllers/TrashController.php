<?php

declare(strict_types=1);

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Actions\RestoreTrashedRecord;
use App\Domain\Admin\Http\Requests\RestoreTrashedRecordRequest;
use App\Domain\Admin\Support\TrashDirectory;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TrashController
{
    public function index(Request $request, TrashDirectory $directory): JsonResponse
    {
        return response()->json($directory->page($request, $this->user($request)));
    }

    public function restore(RestoreTrashedRecordRequest $request, string $table, string $id, RestoreTrashedRecord $restore): JsonResponse
    {
        return response()->json(['data' => $restore->handle($table, $id, $this->user($request))]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
