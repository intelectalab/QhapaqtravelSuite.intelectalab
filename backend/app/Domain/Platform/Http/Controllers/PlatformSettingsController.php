<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Admin\Support\Branding;
use App\Domain\Iam\Support\MfaPolicy;
use App\Domain\Platform\Actions\UpdateFormProtection;
use App\Domain\Platform\Actions\UpdateMfaPolicy;
use App\Domain\Platform\Actions\UpdateOutgoingMail;
use App\Domain\Platform\Actions\UpdatePlatformSettings;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\OutgoingMail;
use App\Domain\Platform\Support\PlatformBranding;
use App\Domain\Platform\Support\PlatformLogo;
use App\Domain\Platform\Support\PlatformNotifications;
use App\Domain\Platform\Support\PlatformSearch;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Shared\Errors\ApiException;
use App\Http\Middleware\EnsurePlatformUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PlatformSettingsController
{
    public function notifications(Request $request, PlatformNotifications $notifications): JsonResponse
    {
        $user = $this->user($request);

        if (! $user->hasPlatformPermission(EnsurePlatformUser::DEFAULT_PERMISSION)) {
            return response()->json(['data' => [], 'meta' => ['unread_count' => 0, 'can_view_log' => false]]);
        }

        $feed = $notifications->feed($user);

        return response()->json(['data' => $feed['items'], 'meta' => ['unread_count' => $feed['unread'], 'can_view_log' => false]]);
    }

    public function readNotifications(Request $request, PlatformNotifications $notifications): JsonResponse
    {
        return response()->json(['data' => ['marked' => $notifications->readAll($this->user($request))]]);
    }

    public function search(Request $request, PlatformSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:'.PlatformSearch::MIN, 'max:80']], ['q.*' => 'Escribe al menos '.PlatformSearch::MIN.' caracteres.']);

        return response()->json(['data' => $search->search($data['q']), 'meta' => ['scope' => 'platform']]);
    }

    public function branding(PlatformBranding $branding): JsonResponse
    {
        return response()->json(['data' => $branding->overview()]);
    }

    public function saveBranding(Request $request, PlatformBranding $branding): JsonResponse
    {
        $data = $request->validate([
            'brand' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'menu' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'tile_variant' => ['required', Rule::in(array_keys(Branding::VARIANTS))],
        ], ['*.regex' => 'Elige un color válido (#RRGGBB).', 'tile_variant.*' => 'Elige un diseño de tarjeta.']);

        return response()->json(['data' => ['changed' => $branding->save(array_map('strtolower', $data), $this->user($request))]]);
    }

    public function resetBranding(Request $request, PlatformBranding $branding): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']], ['reason.*' => 'Escribe el motivo (mínimo 3 caracteres).']);
        $branding->reset($data['reason'], $this->user($request));

        return response()->json(['data' => ['reset' => true]]);
    }

    public function saveLogo(Request $request, PlatformLogo $logo): JsonResponse
    {
        $data = $request->validate(['mark' => ['required', Rule::in(array_keys(PlatformLogo::MARKS))]], ['mark.*' => 'Elige uno de los logos disponibles.']);
        $logo->choose($data['mark'], $this->user($request));

        return response()->json(['data' => $logo->overview()]);
    }

    public function saveProduct(Request $request, ProductName $product): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[\pL\pN][\pL\pN .&-]*$/u'],
            'legal_name' => ['nullable', 'string', 'max:120'],
            'assistant' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[\pL\pN][\pL\pN .-]*$/u'],
        ], [
            'name.required' => 'Escribe el nombre del producto.',
            'name.*' => 'Usa de 2 a 40 letras o números; se permiten espacios, punto, guion y &.',
            'legal_name.*' => 'La razón social admite hasta 120 caracteres.',
            'assistant.required' => 'Escribe el nombre del asistente.',
            'assistant.*' => 'Usa de 2 a 30 letras o números; se permiten espacios, punto y guion.',
        ]);
        $changed = $product->save($data, $this->user($request));

        return response()->json(['data' => $product->overview(), 'meta' => ['changed' => $changed]]);
    }

    public function updateFormProtection(Request $request, UpdateFormProtection $forms): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'site_key' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_-]*$/'],
            'secret' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]*$/'],
        ], [
            'enabled.*' => 'Indica si la protección queda activa.',
            'site_key.*' => 'Pega la clave del sitio tal como la muestra Cloudflare.',
            'secret.*' => 'Pega la clave secreta tal como la muestra Cloudflare.',
        ]);

        return response()->json(['data' => $forms->update((bool) $data['enabled'], (string) ($data['site_key'] ?? ''), $data['secret'] ?? null, $this->user($request))]);
    }

    public function updateMfaPolicy(Request $request, UpdateMfaPolicy $policy): JsonResponse
    {
        $data = $request->validate([
            'off' => ['required', 'boolean'],
            'mode' => ['required', Rule::in(array_keys(MfaPolicy::MODES))],
            'roles' => ['present', 'array'],
            'roles.*' => ['string', Rule::in(MfaPolicy::baseRoleCodes())],
            'console' => ['sometimes', 'boolean'],
        ], [
            'off.*' => 'Indica si se pide el código de verificación.',
            'mode.*' => 'Elige quién decide los roles que piden código.',
            'roles.*' => 'Elige roles de la lista.',
            'console.*' => 'Indica si se pide el código al equipo de la consola.',
        ]);

        return response()->json(['data' => $policy->update((bool) $data['off'], (string) $data['mode'], $data['roles'], $this->user($request), array_key_exists('console', $data) ? (bool) $data['console'] : null)]);
    }

    public function updateOutgoingMail(Request $request, UpdateOutgoingMail $mail): JsonResponse
    {
        $enabled = $request->boolean('enabled');
        $required = $enabled ? 'required' : 'nullable';
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'provider' => ['sometimes', Rule::in(array_keys(OutgoingMail::PROVIDERS))],
            'host' => [$required, 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => [$required, 'integer', 'min:1', 'max:65535'],
            'encryption' => ['required', Rule::in(OutgoingMail::ENCRYPTIONS)],
            'username' => [$required, 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => [$required, 'email', 'max:190'],
            'from_name' => ['nullable', 'string', 'max:120'],
            'ses_webhook_secret' => ['nullable', 'string', 'min:16', 'max:255'],
        ], [
            'ses_webhook_secret.*' => 'El secreto de acuses del correo debe tener entre 16 y 255 caracteres.',
            'enabled.*' => 'Indica si el correo de salida queda activo.',
            'provider.*' => 'Elige un proveedor de la lista.',
            'host.*' => 'Escribe el servidor de salida, por ejemplo mail.tudominio.com.',
            'port.*' => 'El puerto va de 1 a 65535. Con SSL suele ser 465 y con STARTTLS, 587.',
            'encryption.*' => 'Elige el cifrado.',
            'username.*' => 'Escribe el usuario del buzón, casi siempre la dirección completa.',
            'password.*' => 'La contraseña no puede pasar de 255 caracteres.',
            'from_address.*' => 'Escribe un remitente válido.',
            'from_name.*' => 'El nombre del remitente no puede pasar de 120 caracteres.',
        ]);

        return response()->json(['data' => $mail->update($data, $request->input('password'), $this->user($request), ['ses' => $data['ses_webhook_secret'] ?? null])]);
    }

    public function testOutgoingMail(Request $request, UpdateOutgoingMail $mail): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'email', 'max:190'],
            'host' => ['sometimes', 'nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
            'encryption' => ['sometimes', Rule::in(OutgoingMail::ENCRYPTIONS)],
            'username' => ['sometimes', 'nullable', 'string', 'max:190'],
            'password' => ['sometimes', 'nullable', 'string', 'max:255'],
            'from_address' => ['sometimes', 'nullable', 'email', 'max:190'],
            'from_name' => ['sometimes', 'nullable', 'string', 'max:120'],
        ], [
            'to.*' => 'Escribe el correo que recibirá la prueba.',
            'host.*' => 'Escribe el servidor de salida, por ejemplo mail.tudominio.com.',
            'port.*' => 'El puerto va de 1 a 65535. Con SSL suele ser 465 y con STARTTLS, 587.',
            'encryption.*' => 'Elige el cifrado.',
            'username.*' => 'Escribe el usuario del buzón, casi siempre la dirección completa.',
            'password.*' => 'La contraseña no puede pasar de 255 caracteres.',
            'from_address.*' => 'Escribe un remitente válido.',
            'from_name.*' => 'El nombre del remitente no puede pasar de 120 caracteres.',
        ]);
        $draft = $request->has('host') ? array_intersect_key($data, array_flip(['host', 'port', 'encryption', 'username', 'from_address', 'from_name'])) : null;

        return response()->json(['data' => $mail->sendTest(mb_strtolower((string) $data['to']), $this->user($request), $draft, $request->input('password'))]);
    }

    public function settings(UpdatePlatformSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->overview()]);
    }

    public function updateSettings(Request $request, string $section, UpdatePlatformSettings $settings, PlatformSettings $values): JsonResponse
    {
        $expected = IfMatch::from($request);
        IfMatch::assertMatches($expected, $values->version(), 'La configuración');

        $data = $request->validate(match ($section) {
            'issuer' => [
                'name' => ['required', 'string', 'max:160'],
                'ruc' => ['required', 'regex:/^20\d{9}$/'],
                'address' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:160'],
                'web' => ['nullable', 'string', 'max:120'],
            ],
            'taxes' => ['igv_pct' => ['required', 'numeric', 'min:0', 'max:30']],
            'notices' => [
                'trial_days' => ['required', 'array', 'min:1', 'max:5'],
                'trial_days.*' => ['integer', 'min:0', 'max:30'],
                'usage_warn_pct' => ['required', 'integer', 'min:50', 'max:99'],
                'api_key_days' => ['required', 'integer', 'min:1', 'max:30'],
            ],
            'jobs' => ['catch_up' => ['required', 'boolean']],
            'oauth' => [
                'code_minutes' => ['required', 'integer', 'between:'.implode(',', PlatformSettings::OAUTH_LIMITS['code_minutes'])],
                'access_minutes' => ['required', 'integer', 'between:'.implode(',', PlatformSettings::OAUTH_LIMITS['access_minutes'])],
                'refresh_days' => ['required', 'integer', 'between:'.implode(',', PlatformSettings::OAUTH_LIMITS['refresh_days'])],
            ],
            default => throw ApiException::notFound('La sección no existe.'),
        }, [
            'code_minutes.*' => 'El código de autorización vence entre 1 y 10 minutos (RFC 6749 recomienda 10 como máximo).',
            'access_minutes.*' => 'El token de acceso vence entre 5 y 1440 minutos.',
            'refresh_days.*' => 'El token de renovación vence entre 1 y 90 días.',
            'catch_up.*' => 'Indica si los procesos perdidos se recuperan.',
            'ruc.*' => 'El RUC del emisor tiene 11 dígitos y empieza con 20.',
            'email.*' => 'Escribe un correo válido.',
            'igv_pct.*' => 'El IGV va de 0 a 30 %.',
            'trial_days.*' => 'Elige entre 1 y 5 días de aviso, de 0 a 30.',
            'usage_warn_pct.*' => 'El aviso de uso va de 50 a 99 %.',
            'api_key_days.*' => 'El aviso de llaves va de 1 a 30 días.',
        ]);

        return response()->json(['data' => ['changed' => $settings->update($section, $data, $this->user($request)), 'lock_version' => $values->version()]]);
    }

    private function user(Request $request): PlatformUser
    {
        $user = $request->user('sanctum');
        assert($user instanceof PlatformUser);

        return $user;
    }
}
