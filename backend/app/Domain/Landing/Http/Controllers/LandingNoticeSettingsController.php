<?php

declare(strict_types=1);

namespace App\Domain\Landing\Http\Controllers;

use App\Domain\Landing\Actions\UpdateLandingNoticeSettings;
use App\Domain\Landing\Support\LandingNoticeSettings;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class LandingNoticeSettingsController
{
    public function comments(): JsonResponse
    {
        return response()->json(['data' => LandingNoticeSettings::commentsSummary()]);
    }

    public function updateComments(Request $request, UpdateLandingNoticeSettings $update): JsonResponse
    {
        $data = $request->validate([
            'recipients' => ['required', Rule::in(array_keys(LandingNoticeSettings::RECIPIENTS))],
            'minutes' => ['required', 'integer', Rule::in(LandingNoticeSettings::MINUTES)],
        ], [
            'recipients.*' => 'Elige quién recibe el aviso por correo.',
            'minutes.*' => 'Elige cada cuánto puede salir el aviso.',
        ]);

        return response()->json(['data' => $update->comments($data, PlatformShowcaseController::user($request))]);
    }

    public function newsletter(): JsonResponse
    {
        return response()->json(['data' => LandingNoticeSettings::newsletterSummary()]);
    }

    public function updateNewsletter(Request $request, UpdateLandingNoticeSettings $update): JsonResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:'.LandingNoticeSettings::NOTE_MAX],
            'max_posts' => ['required', 'integer', 'between:1,'.LandingNoticeSettings::MAX_POSTS],
        ], [
            'note.*' => 'La nota del mes admite hasta '.LandingNoticeSettings::NOTE_MAX.' caracteres.',
            'max_posts.*' => 'Los artículos por boletín van de 1 a '.LandingNoticeSettings::MAX_POSTS.'.',
        ]);

        return response()->json(['data' => $update->newsletter($data, PlatformShowcaseController::user($request))]);
    }
}
