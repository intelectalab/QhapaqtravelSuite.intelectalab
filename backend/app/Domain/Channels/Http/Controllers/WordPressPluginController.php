<?php

declare(strict_types=1);

namespace App\Domain\Channels\Http\Controllers;

use App\Domain\Channels\Actions\ConnectWordPressSite;
use App\Domain\Channels\Actions\ManageWordPressKey;
use App\Domain\Channels\Support\WordPressPlugin;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class WordPressPluginController
{
    public function storeKey(Request $request, ManageWordPressKey $manage): JsonResponse
    {
        return response()->json(['data' => $manage->generate($this->user($request))], 201);
    }

    public function destroyKey(Request $request, ManageWordPressKey $manage): JsonResponse
    {
        return response()->json(['data' => $manage->revoke($this->user($request))]);
    }

    public function download(): Response
    {
        $manifest = WordPressPlugin::manifest();

        if ($manifest === null) {
            throw ApiException::notFound('El paquete del plugin de WordPress no está disponible en este servidor.');
        }

        $version = preg_replace('/[^0-9A-Za-z.\-]/', '', (string) ($manifest['version'] ?? '')) ?: 'actual';

        return response((string) file_get_contents(WordPressPlugin::archive()), 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.WordPressPlugin::SLUG.'-'.$version.'.zip"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function connect(Request $request, ConnectWordPressSite $connect): JsonResponse
    {
        $data = $this->site($request, ['plugin_version' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/']]);

        return response()->json(['data' => $connect->connect($this->code($request), $data['site_url'], $data['plugin_version'] ?? null)]);
    }

    public function verify(Request $request, ConnectWordPressSite $connect): JsonResponse
    {
        $data = $this->site($request);

        return response()->json(['data' => $connect->verify($this->code($request), $data['site_url'])]);
    }

    private function site(Request $request, array $extra = []): array
    {
        return $request->validate([
            'site_url' => ['required', 'string', 'max:300', 'url:http,https'],
            ...$extra,
        ], [
            'site_url.*' => 'Envía la dirección pública del sitio, con http:// o https://.',
            'plugin_version.*' => 'La versión del plugin no es válida.',
        ]);
    }

    private function code(Request $request): string
    {
        $code = (string) $request->bearerToken();

        if ($code === '') {
            throw ApiException::unauthorized('WP_KEY_INVALID', 'Falta la clave de conexión del plugin.');
        }

        return $code;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
