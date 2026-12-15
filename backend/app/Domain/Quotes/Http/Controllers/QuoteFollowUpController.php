<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Http\Controllers;

use App\Domain\Iam\Models\User;
use App\Domain\Quotes\Actions\QuoteFollowUps;
use App\Domain\Quotes\Support\FollowUpSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QuoteFollowUpController
{
    public function show(Request $request, string $code, QuoteFollowUps $followUps): JsonResponse
    {
        return response()->json(['data' => $followUps->show($code, $this->user($request))]);
    }

    public function pause(Request $request, string $code, QuoteFollowUps $followUps): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']], ['note.*' => 'El motivo tiene hasta 300 caracteres.']);
        $followUps->pause($code, $data['note'] ?? null, $this->user($request));

        return response()->json(['data' => $followUps->show($code, $this->user($request))]);
    }

    public function resume(Request $request, string $code, QuoteFollowUps $followUps): JsonResponse
    {
        $followUps->resume($code, $this->user($request));

        return response()->json(['data' => $followUps->show($code, $this->user($request))]);
    }

    public function stop(Request $request, string $code, QuoteFollowUps $followUps): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']], ['note.*' => 'El motivo tiene hasta 300 caracteres.']);
        $followUps->stop($code, $data['note'] ?? null, $this->user($request));

        return response()->json(['data' => $followUps->show($code, $this->user($request))]);
    }

    public function settings(Request $request, FollowUpSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->overview($this->user($request))]);
    }

    public function updateSettings(Request $request, FollowUpSettings $settings): JsonResponse
    {
        $data = $request->validate(FollowUpSettings::rules(), FollowUpSettings::messages());

        return response()->json(['data' => $settings->save($data, $this->user($request), isset($data['lock_version']) ? (int) $data['lock_version'] : null)]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
