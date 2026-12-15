<?php

declare(strict_types=1);

namespace App\Domain\Growth\Http\Controllers;

use App\Domain\Growth\Ota\OtaCatalog;
use App\Domain\Growth\Ota\OtaChannel;
use App\Domain\Growth\Ota\OtaPlatformSettings;
use App\Domain\Integrations\Contracts\OtaConnector;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Showcase\Http\Controllers\PlatformShowcaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class OtaPlatformController
{
    public const ENTITY = 'Conexión de plataforma con OTA';

    public function __construct(private readonly OtaPlatformSettings $settings, private readonly PlatformSession $session) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->summary()]);
    }

    public function update(Request $request, string $ota): JsonResponse
    {
        $this->known($ota);
        $fields = array_keys(OtaPlatformSettings::SECRETS[$ota] ?? []);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in(array_keys(OtaPlatformSettings::MODES))],
            'secrets' => ['nullable', 'array:'.implode(',', $fields)],
            'secrets.*' => ['nullable', 'string', 'min:4', 'max:200'],
        ], [
            'enabled.*' => 'Indica si la conexión queda encendida.',
            'mode.*' => 'Elige pruebas o producción.',
            'secrets.*' => 'Cada clave va de 4 a 200 caracteres.',
        ]);
        $actor = PlatformShowcaseController::user($request);
        $secrets = array_filter((array) ($data['secrets'] ?? []), fn ($value): bool => trim((string) $value) !== '');
        $missing = array_diff($this->settings->missing($ota), array_keys($secrets));

        if ((bool) $data['enabled'] && $missing !== []) {
            throw ApiException::unprocessable('CFG-OTA-01', 'Para encender '.OtaCatalog::protocol($ota)['label'].' guarda todas sus claves.', ['field' => 'secrets.'.reset($missing)]);
        }

        $changes = array_filter([
            'Estado' => $this->settings->enabled($ota) === (bool) $data['enabled'] ? null : [$this->settings->enabled($ota) ? 'encendida' : 'apagada', $data['enabled'] ? 'encendida' : 'apagada'],
            'Ambiente' => $this->settings->mode($ota) === $data['mode'] ? null : [OtaPlatformSettings::MODES[$this->settings->mode($ota)], OtaPlatformSettings::MODES[$data['mode']]],
            ...collect($secrets)->mapWithKeys(fn ($value, string $field): array => [
                OtaPlatformSettings::SECRETS[$ota][$field] => $this->settings->secret($ota, $field) === trim((string) $value) ? null : [$this->settings->secret($ota, $field) === '' ? null : 'configurada', 'cambiada'],
            ])->all(),
        ]);

        if ($changes === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($ota, $data, $secrets, $changes, $actor): void {
            $this->settings->store($ota, (bool) $data['enabled'], (string) $data['mode'], $secrets, null, (string) $actor->getKey());

            foreach ($changes as $field => [$before, $after]) {
                $this->session->log(self::ENTITY, OtaCatalog::protocol($ota)['label'].' · '.$field, 'actualizar', $before, $after, $actor);
            }
        });

        return response()->json(['data' => $this->summary()]);
    }

    public function test(Request $request, string $ota, OtaConnector $connector): JsonResponse
    {
        $this->known($ota);
        $actor = PlatformShowcaseController::user($request);

        if (! $this->settings->enabled($ota)) {
            throw ApiException::conflict('CFG-OTA-02', 'Enciende la conexión antes de probarla.');
        }

        $result = $ota === 'getyourguide'
            ? $connector->verify($ota, 'plataforma', "plataforma-{$ota}")
            : null;
        $test = [
            'ok' => $result === null ? true : $result->ok,
            'message' => $result === null ? 'Esta OTA no tiene una llamada de prueba: la cuenta se valida al conectar cada agencia.' : ($result->ok ? 'La OTA aceptó las credenciales.' : (string) $result->message),
            'at' => now()->utc()->toIso8601String(),
        ];

        DB::connection('pgsql_platform')->transaction(function () use ($ota, $test, $actor): void {
            $this->settings->store($ota, $this->settings->enabled($ota), $this->settings->mode($ota), [], $test, (string) $actor->getKey());
            $this->session->log(self::ENTITY, OtaCatalog::protocol($ota)['label'], 'probar', null, $test['ok'] ? 'aceptada' : 'rechazada: '.$test['message'], $actor);
        });

        return response()->json(['data' => [...$this->summary(), 'test' => $test]]);
    }

    private function summary(): array
    {
        return ['otas' => $this->settings->summary(OtaChannel::inboundBase()), 'modes' => OtaPlatformSettings::MODES, 'secret_fields' => OtaPlatformSettings::SECRETS];
    }

    private function known(string $ota): void
    {
        if (! OtaCatalog::real($ota)) {
            throw ApiException::notFound('Esa OTA no tiene conexión de plataforma.');
        }
    }
}
