<?php

declare(strict_types=1);

namespace App\Domain\Help\Support;

use App\Domain\Iam\Models\User;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantDatabase;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RuleHelp
{
    public const LABEL = 'Por qué ocurre esto';

    public function __construct(private readonly HelpLibrary $library, private readonly TenantDatabase $tenants) {}

    public static function target(?string $code): ?array
    {
        $code = trim((string) $code);

        if ($code === '') {
            return null;
        }

        $codes = (array) config('help_rules.codes', []);

        if (array_key_exists($code, $codes)) {
            return self::entry($codes[$code]);
        }

        $prefixes = (array) config('help_rules.prefixes', []);
        $parts = explode('-', $code);

        while (count($parts) > 1) {
            array_pop($parts);
            $prefix = implode('-', $parts);

            if (array_key_exists($prefix, $prefixes)) {
                return self::entry($prefixes[$prefix]);
            }
        }

        return null;
    }

    public function forException(ApiException $exception, mixed $user): ?array
    {
        $target = $exception->helpSlug() !== null
            ? ['slug' => $exception->helpSlug(), 'section' => $exception->helpSection()]
            : self::target($exception->ruleCode);

        if ($target === null) {
            return null;
        }

        try {
            return $this->resolve($user, $target['slug'], $target['section']);
        } catch (Throwable) {
            return null;
        }
    }

    public function resolve(mixed $user, string $slug, ?string $section = null): ?array
    {
        $row = match (true) {
            $user instanceof User => $this->tenants->run((string) $user->tenant_id, fn (): ?object => $this->library->find($user, $slug)),
            $user instanceof PlatformUser => $this->platform($slug),
            default => null,
        };

        if ($row === null) {
            return null;
        }

        return [
            'slug' => (string) $row->slug,
            'title' => ProductName::text((string) $row->title),
            'audience' => (string) $row->audience,
            'label' => self::LABEL,
            'section' => self::section($row, $section),
        ];
    }

    public static function section(object $row, ?string $fragment): ?array
    {
        $needle = HelpArticleShape::normalize((string) $fragment);

        if ($needle === '') {
            return null;
        }

        foreach (HelpArticleShape::decode($row->faqs) as $index => $faq) {
            if (str_contains(HelpArticleShape::normalize((string) ($faq['question'] ?? '')), $needle)) {
                return ['kind' => 'faq', 'index' => (int) $index, 'title' => ProductName::text((string) $faq['question'])];
            }
        }

        foreach (HelpArticleShape::decode($row->steps) as $index => $step) {
            if (str_contains(HelpArticleShape::normalize((string) ($step['title'] ?? '')), $needle)) {
                return ['kind' => 'step', 'index' => (int) $index, 'title' => ProductName::text((string) $step['title'])];
            }
        }

        return null;
    }

    private function platform(string $slug): ?object
    {
        return DB::connection('pgsql_platform')->table('help_articles')
            ->whereNull('tenant_id')
            ->where('audience', 'platform')
            ->where('status', 'published')
            ->where('slug', $slug)
            ->first(HelpArticleShape::COLUMNS);
    }

    private static function entry(mixed $value): ?array
    {
        $entry = is_string($value) ? ['slug' => $value] : (is_array($value) ? $value : []);
        $slug = trim((string) ($entry['slug'] ?? ''));

        if ($slug === '') {
            return null;
        }

        $section = isset($entry['section']) ? trim((string) $entry['section']) : '';

        return ['slug' => $slug, 'section' => $section === '' ? null : $section];
    }
}
