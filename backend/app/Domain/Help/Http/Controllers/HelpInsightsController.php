<?php

declare(strict_types=1);

namespace App\Domain\Help\Http\Controllers;

use App\Domain\Help\Support\FirstSteps;
use App\Domain\Help\Support\HelpArticleShape;
use App\Domain\Help\Support\HelpLibrary;
use App\Domain\Help\Support\HelpSignals;
use App\Domain\Iam\Models\User;
use App\Domain\Iam\Support\AccessMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class HelpInsightsController
{
    public function __construct(private readonly HelpSignals $signals, private readonly HelpLibrary $library, private readonly FirstSteps $steps, private readonly AccessMap $access) {}

    public function firstSteps(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->steps->for($this->user($request))]);
    }

    public function dismissFirstSteps(Request $request): JsonResponse
    {
        $this->steps->dismiss($this->user($request));

        return response()->json(['data' => null]);
    }

    public function signal(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['panel', 'article'])],
            'path' => ['required_if:kind,panel', 'nullable', 'string', 'max:300'],
            'slug' => ['required_if:kind,article', 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/'],
            'seconds' => ['required_if:kind,article', 'nullable', 'integer', 'min:0', 'max:86400'],
        ], [
            'kind.*' => 'Indica la señal: panel o article.',
            'path.*' => 'Indica la pantalla en la que se abrió la ayuda.',
            'slug.*' => 'Indica el artículo leído.',
            'seconds.*' => 'Indica los segundos de lectura.',
        ]);
        $user = $this->user($request);
        $recorded = false;

        if ($this->access->allows($user, '/ayuda')) {
            $recorded = $data['kind'] === 'panel'
                ? $this->signals->panel($user, (string) $data['path'])
                : $this->library->find($user, (string) $data['slug']) !== null && $this->signals->article($user, (string) $data['slug'], (int) $data['seconds']);
        }

        return response()->json(['data' => ['recorded' => $recorded]], 202);
    }

    public function insights(Request $request): JsonResponse
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', Rule::in(HelpSignals::PERIODS)],
            'role' => ['nullable', 'string', Rule::in(HelpArticleShape::backofficeRoles())],
        ], [
            'days.*' => 'Elige un periodo de 7, 30 o 90 días.',
            'role.*' => 'Elige un rol del back-office.',
        ]);

        return response()->json(['data' => $this->signals->report((int) ($data['days'] ?? 30), $data['role'] ?? null)]);
    }

    public function resolveSearch(Request $request): JsonResponse
    {
        $data = $request->validate(['query' => ['required', 'string', 'min:2', 'max:160']], ['query.*' => 'Indica la búsqueda que ya atendiste.']);

        return response()->json(['data' => ['resolved' => $this->signals->resolve($data['query'])]]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
