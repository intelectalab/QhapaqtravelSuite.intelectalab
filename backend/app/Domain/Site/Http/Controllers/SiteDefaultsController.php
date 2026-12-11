<?php

declare(strict_types=1);

namespace App\Domain\Site\Http\Controllers;

use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\PlatformSettings;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Site\Support\SiteDesign;
use App\Domain\Site\Support\SiteNavDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SiteDefaultsController
{
    public const ENTITY = 'Sitios nuevos de las agencias';

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->overview()]);
    }

    public function update(Request $request, PlatformSession $session): JsonResponse
    {
        $data = $request->validate([
            'nav_visible' => ['present', 'array', 'min:1'],
            'nav_visible.*' => ['string', 'distinct', 'in:'.implode(',', array_keys(SiteDesign::NAV_LINKS))],
        ], [
            'nav_visible.min' => 'Deja al menos una página visible en el menú.',
            'nav_visible.*.in' => 'Esa página no existe en el menú del sitio.',
            'nav_visible.*.distinct' => 'Esa página ya está en la lista.',
        ]);

        $before = SiteNavDefaults::platformVisible();
        $after = SiteNavDefaults::clean($data['nav_visible']);

        if ($before === $after) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        $actor = $request->user('sanctum');
        assert($actor instanceof PlatformUser);

        DB::connection('pgsql_platform')->transaction(function () use ($before, $after, $actor, $session): void {
            PlatformSettings::write(SiteNavDefaults::PLATFORM_KEY, ['nav_visible' => $after], (string) $actor->getKey());
            $session->log(self::ENTITY, 'Páginas visibles de fábrica', 'actualizar', $this->labels($before), $this->labels($after), $actor);
        });

        return response()->json(['data' => $this->overview()]);
    }

    private function overview(): array
    {
        $updated = DB::connection('pgsql_platform')->table('platform_settings')->where('key', SiteNavDefaults::PLATFORM_KEY)->value('updated_at');

        return [
            'nav_visible' => SiteNavDefaults::platformVisible(),
            'factory' => SiteNavDefaults::factoryVisible(),
            'pages' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(SiteDesign::NAV_LINKS), SiteDesign::NAV_LINKS),
            'updated_at' => $updated !== null ? Carbon::parse((string) $updated)->toIso8601String() : null,
        ];
    }

    private function labels(array $ids): string
    {
        return implode(', ', array_map(fn (string $id): string => SiteDesign::NAV_LINKS[$id], $ids));
    }
}
