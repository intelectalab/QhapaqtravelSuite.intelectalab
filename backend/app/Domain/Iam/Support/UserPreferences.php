<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Support\Facades\DB;

final class UserPreferences
{
    public const THEMES = ['light', 'dark'];

    public const PANELS = ['executive', 'manager', 'sales', 'operations', 'finance', 'accounting'];

    public const MAX_SCREENS = 150;

    public const MAX_BLOCKS = 40;

    public static function rules(): array
    {
        return [
            'theme' => ['sometimes', 'string', 'in:'.implode(',', self::THEMES)],
            'menu' => ['sometimes', 'nullable', 'array:added,removed,full'],
            'menu.added' => ['present_with:menu.full', 'array', 'max:'.self::MAX_SCREENS],
            'menu.removed' => ['present_with:menu.full', 'array', 'max:'.self::MAX_SCREENS],
            'menu.added.*' => ['string', 'max:120', 'regex:/^\//'],
            'menu.removed.*' => ['string', 'max:120', 'regex:/^\//'],
            'menu.full' => ['present_with:menu.added,menu.removed', 'boolean'],
            'home' => ['sometimes', 'array:'.implode(',', self::PANELS)],
            'home.*' => ['nullable', 'array', 'max:'.self::MAX_BLOCKS],
            'home.*.*' => ['string', 'max:60'],
        ];
    }

    public static function themeRules(): array
    {
        return ['theme' => ['required', 'string', 'in:'.implode(',', self::THEMES)]];
    }

    public static function messages(): array
    {
        $menu = 'No pudimos leer tu menú. Recarga la página e inténtalo de nuevo.';
        $home = 'No pudimos leer tu inicio. Recarga la página e inténtalo de nuevo.';

        return [
            'theme' => 'Elige el tema claro u oscuro.',
            'menu' => $menu,
            'menu.*' => $menu,
            'menu.*.*' => $menu,
            'home' => $home,
            'home.*' => $home,
            'home.*.*' => $home,
        ];
    }

    public static function present(User|PlatformUser $user): array
    {
        $stored = $user->preferences ?? [];

        return [
            'theme' => $stored['theme'] ?? null,
            'menu' => $stored['menu'] ?? null,
            'home' => (object) ($stored['home'] ?? []),
        ];
    }

    public function save(User $user, array $changes): array
    {
        DB::transaction(function () use ($user, $changes): void {
            $stored = User::query()->whereKey($user->getKey())->lock('for no key update')->firstOrFail()->preferences ?? [];

            if (array_key_exists('theme', $changes)) {
                $stored['theme'] = $changes['theme'];
            }

            if (array_key_exists('menu', $changes)) {
                $stored['menu'] = $changes['menu'] === null ? null : self::menu($changes['menu']);
            }

            foreach ($changes['home'] ?? [] as $panel => $blocks) {
                $stored['home'][$panel] = $blocks === null ? null : array_values(array_unique($blocks));
            }

            $stored['home'] = array_filter($stored['home'] ?? [], fn (?array $blocks): bool => $blocks !== null);
            $user->preferences = array_filter($stored, fn (mixed $value): bool => $value !== null && $value !== []);
            $user->save();
        });

        return self::present($user);
    }

    private static function menu(array $menu): array
    {
        return [
            'added' => array_values(array_unique($menu['added'] ?? [])),
            'removed' => array_values(array_unique($menu['removed'] ?? [])),
            'full' => (bool) ($menu['full'] ?? false),
        ];
    }
}
