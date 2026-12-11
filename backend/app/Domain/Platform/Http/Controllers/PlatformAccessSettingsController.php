<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Iam\Support\LockoutPolicy;
use App\Domain\Platform\Actions\UpdateAccessSettings;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\MailSenderName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PlatformAccessSettingsController
{
    public function __construct(private readonly UpdateAccessSettings $settings) {}

    public function sender(MailSenderName $sender): JsonResponse
    {
        return response()->json(['data' => $sender->overview()]);
    }

    public function saveSender(Request $request): JsonResponse
    {
        $data = $request->validate(['mode' => ['required', Rule::in(array_keys(MailSenderName::MODES))]], ['mode.*' => 'Elige cómo se llama el remitente.']);

        return response()->json(['data' => $this->settings->saveSender((string) $data['mode'], $this->user($request))]);
    }

    public function lockout(): JsonResponse
    {
        return response()->json(['data' => $this->settings->lockoutOverview()]);
    }

    public function saveLockout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'attempts' => ['required', 'integer', 'between:'.LockoutPolicy::ATTEMPTS[0].','.LockoutPolicy::ATTEMPTS[1]],
            'minutes' => ['required', 'integer', 'between:'.LockoutPolicy::MINUTES[0].','.LockoutPolicy::MINUTES[1]],
            'notify' => ['required', 'boolean'],
        ], [
            'attempts.*' => 'Los intentos van de '.LockoutPolicy::ATTEMPTS[0].' a '.LockoutPolicy::ATTEMPTS[1].'.',
            'minutes.*' => 'El bloqueo dura de '.LockoutPolicy::MINUTES[0].' a '.LockoutPolicy::MINUTES[1].' minutos.',
            'notify.*' => 'Indica si se avisa por correo.',
        ]);

        return response()->json(['data' => $this->settings->saveLockout((int) $data['attempts'], (int) $data['minutes'], (bool) $data['notify'], $this->user($request))]);
    }

    private function user(Request $request): PlatformUser
    {
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return $user;
    }
}
