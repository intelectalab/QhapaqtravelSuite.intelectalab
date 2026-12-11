<?php

declare(strict_types=1);

namespace App\Domain\Crm\Http\Controllers;

use App\Domain\Crm\Actions\ClientDataExports;
use App\Domain\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClientDataExportController
{
    public function __construct(private readonly ClientDataExports $exports) {}

    public function index(Request $request, string $code): JsonResponse
    {
        return response()->json(['data' => $this->exports->list($code, $this->user($request))]);
    }

    public function store(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['case' => ['nullable', 'string', 'max:30']], ['case.*' => 'La solicitud ARCO no es válida.']);

        return response()->json(['data' => $this->exports->request($code, $data['case'] ?? null, $this->user($request))], 202);
    }

    public function download(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->exports->download($id, $this->user($request))]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
