<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Showcase\Acme\AcmeSettings;
use App\Domain\Showcase\Acme\ManageCertificates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CertificatesController
{
    public function show(ManageCertificates $certificates): JsonResponse
    {
        return response()->json(['data' => $certificates->overview()]);
    }

    public function update(Request $request, ManageCertificates $certificates): JsonResponse
    {
        $expected = (int) IfMatch::from($request);
        $data = $request->validate([
            'directory' => ['required', Rule::in(AcmeSettings::DIRECTORIES)],
            'directory_url' => ['nullable', 'string', 'max:300'],
            'email' => ['required', 'email', 'max:160'],
            'alert_days' => ['required', 'integer', 'between:'.implode(',', AcmeSettings::ALERT_DAYS)],
            'wildcard_mode' => ['required', Rule::in(AcmeSettings::WILDCARD_MODES)],
            'wildcard_provider' => ['nullable', 'string', 'max:60'],
            'wildcard_owner' => ['nullable', 'string', 'max:120'],
        ], [
            'directory.*' => 'Elige el emisor de los certificados.',
            'directory_url.*' => 'La dirección ACME admite hasta 300 caracteres.',
            'email.*' => 'Escribe el correo al que el emisor avisa de vencimientos y cambios.',
            'alert_days.*' => 'El aviso va de 3 a 60 días antes del vencimiento.',
            'wildcard_mode.*' => 'Elige cómo se renueva el certificado comodín.',
            'wildcard_provider.*' => 'El proveedor de DNS admite hasta 60 caracteres.',
            'wildcard_owner.*' => 'El responsable admite hasta 120 caracteres.',
        ]);

        return response()->json(['data' => $certificates->update($data, $expected, $this->user($request))]);
    }

    public function test(Request $request, ManageCertificates $certificates): JsonResponse
    {
        return response()->json(['data' => $certificates->test($this->user($request))]);
    }

    private function user(Request $request): PlatformUser
    {
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return $user;
    }
}
