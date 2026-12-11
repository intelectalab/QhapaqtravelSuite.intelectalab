<?php

declare(strict_types=1);

namespace App\Domain\Admin\Http\Controllers;

use App\Domain\Admin\Support\TrashRecordView;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TrashRecordController
{
    public function __invoke(Request $request, string $table, string $id, TrashRecordView $view): JsonResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        return response()->json(['data' => $view->show($table, $id, $user)]);
    }
}
