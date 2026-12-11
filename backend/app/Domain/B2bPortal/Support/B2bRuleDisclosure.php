<?php

declare(strict_types=1);

namespace App\Domain\B2bPortal\Support;

use App\Domain\Admin\Support\TenantSettings;

final class B2bRuleDisclosure
{
    public const SECTION = 'catalog';

    public const KEY = 'dynamic_rule_names_b2b';

    public const GENERIC = 'Ajuste de precio';

    public function __construct(private readonly TenantSettings $settings) {}

    public static function withDefaults(array $stored): array
    {
        return [self::KEY => (bool) ($stored[self::KEY] ?? true)];
    }

    public function showsNames(): bool
    {
        return self::withDefaults($this->settings->section(self::SECTION))[self::KEY];
    }

    public function present(?array $dynamic): ?array
    {
        if ($dynamic === null || $this->showsNames()) {
            return $dynamic;
        }

        return [...$dynamic, 'rules' => [['code' => 'ajuste', 'name' => self::GENERIC, 'basis' => null, 'adjust_pct' => $dynamic['pct']]]];
    }
}
