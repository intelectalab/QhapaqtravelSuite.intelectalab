<?php

declare(strict_types=1);

namespace App\Domain\Channels\Support;

use Illuminate\Support\Facades\DB;

final class WordPressPlugin
{
    public const SLUG = 'kipucontrol';

    public const CODE_PREFIX = 'wpk1';

    public const CMS = 'WordPress';

    public static function directory(): string
    {
        return resource_path('integraciones/wordpress');
    }

    public static function archive(): string
    {
        return self::directory().'/'.self::SLUG.'.zip';
    }

    public static function manifest(): ?array
    {
        $path = self::directory().'/manifest.json';
        $manifest = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($manifest) && is_file(self::archive()) ? $manifest : null;
    }

    public static function apiUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1';
    }

    public static function code(string $secret): string
    {
        return self::CODE_PREFIX.'.'.rtrim(strtr(base64_encode(self::apiUrl()), '+/', '-_'), '=').'.'.$secret;
    }

    public static function secretOf(string $code): ?string
    {
        $parts = explode('.', trim($code));

        if (count($parts) !== 3 || $parts[0] !== self::CODE_PREFIX || preg_match('/^[A-Za-z0-9]{40}$/', $parts[2]) !== 1) {
            return null;
        }

        return $parts[2];
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public static function domainOf(string $homeUrl): ?string
    {
        $host = mb_strtolower((string) parse_url($homeUrl, PHP_URL_HOST));

        return preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $host) === 1 && strlen($host) <= 190 ? $host : null;
    }

    public function overview(?object $config): array
    {
        $manifest = self::manifest();
        $creator = $config?->plugin_key_created_by ? DB::table('iam_users')->where('id', $config->plugin_key_created_by)->value('name') : null;

        return [
            'plugin' => $manifest === null ? null : [
                'version' => (string) ($manifest['version'] ?? ''),
                'size' => (int) ($manifest['size'] ?? 0),
                'requires_wp' => (string) ($manifest['requires_wp'] ?? ''),
                'requires_php' => (string) ($manifest['requires_php'] ?? ''),
                'sha256' => (string) ($manifest['sha256'] ?? ''),
            ],
            'key' => $config?->plugin_key_hash ? [
                'hint' => (string) $config->plugin_key_hint,
                'created_at' => $config->plugin_key_created_at,
                'created_by' => $creator,
            ] : null,
            'sites' => DB::table('channel_widget_domains')->whereNotNull('plugin_seen_at')->orderByDesc('plugin_seen_at')
                ->get(['id', 'domain', 'status', 'verify_method', 'plugin_version', 'plugin_seen_at'])
                ->map(fn (object $row): array => [
                    'id' => $row->id,
                    'domain' => $row->domain,
                    'status' => $row->status,
                    'verify_method' => $row->verify_method,
                    'version' => $row->plugin_version,
                    'seen_at' => $row->plugin_seen_at,
                    'outdated' => $manifest !== null && $row->plugin_version !== null && version_compare((string) $row->plugin_version, (string) ($manifest['version'] ?? '0'), '<'),
                ])->values()->all(),
        ];
    }
}
