<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Support;

use App\Domain\Tracking\Support\CookielessCounter;
use Illuminate\Support\Carbon;
use Throwable;

final class Attribution
{
    public const DIRECT = '(directo)';

    public const MODELS = ['last' => 'Último contacto', 'first' => 'Primer contacto'];

    private const FLAT = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'ttclid'];

    private const CLICKS = ['gclid', 'fbclid', 'ttclid'];

    public static function rules(): array
    {
        return [
            'attribution' => ['nullable', 'array'],
            'attribution.first' => ['nullable', 'array'],
            'attribution.last' => ['nullable', 'array'],
            ...array_fill_keys(self::FLAT, ['nullable', 'string', 'max:300']),
        ];
    }

    public static function only(array $input): array
    {
        return array_intersect_key($input, array_flip(['attribution', ...self::FLAT]));
    }

    public static function fromInput(array $input): ?array
    {
        $raw = is_array($input['attribution'] ?? null) ? $input['attribution'] : [];
        $flat = array_intersect_key($input, array_flip(self::FLAT));
        $first = self::touch(is_array($raw['first'] ?? null) ? $raw['first'] : []);
        $last = self::touch(is_array($raw['last'] ?? null) ? $raw['last'] : ($flat !== [] ? $flat : []));

        return self::pair($first, $last);
    }

    public static function merge(mixed $existing, ?array $incoming): ?array
    {
        $current = self::decode($existing);

        if ($incoming === null) {
            return $current;
        }

        if ($current === null) {
            return $incoming;
        }

        $last = self::direct($incoming['last'] ?? null) ? ($current['last'] ?? $incoming['last']) : $incoming['last'];

        return self::pair($current['first'] ?? $incoming['first'] ?? null, $last);
    }

    public static function encode(?array $attribution): ?string
    {
        return $attribution === null ? null : json_encode($attribution, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function decode(mixed $value): ?array
    {
        $data = is_string($value) ? json_decode($value, true) : $value;

        if (! is_array($data) || (! is_array($data['first'] ?? null) && ! is_array($data['last'] ?? null))) {
            return null;
        }

        return self::pair(is_array($data['first'] ?? null) ? $data['first'] : null, is_array($data['last'] ?? null) ? $data['last'] : null);
    }

    public static function present(mixed $value): ?array
    {
        $data = self::decode($value);

        if ($data === null) {
            return null;
        }

        $label = fn (?array $touch): ?array => $touch === null ? null : [...$touch, 'label' => self::label($touch)];

        return ['first' => $label($data['first']), 'last' => $label($data['last']), 'same' => $data['first'] === $data['last']];
    }

    public static function label(array $touch): string
    {
        $source = (string) ($touch['source'] ?? self::DIRECT);
        $medium = (string) ($touch['medium'] ?? '');

        return $source === self::DIRECT ? 'Directo' : ($medium === '' || $medium === '(ninguno)' ? $source : "{$source} / {$medium}");
    }

    public static function direct(?array $touch): bool
    {
        return $touch === null || (($touch['source'] ?? self::DIRECT) === self::DIRECT && ($touch['campaign'] ?? null) === null);
    }

    private static function pair(?array $first, ?array $last): ?array
    {
        if ($first === null && $last === null) {
            return null;
        }

        $first ??= $last;
        $last = $last === null || (self::direct($last) && ! self::direct($first)) ? $first : $last;

        return ['first' => $first, 'last' => $last];
    }

    private static function touch(array $raw): ?array
    {
        $pick = fn (string ...$keys): ?string => collect($keys)->map(fn (string $key): string => is_scalar($raw[$key] ?? null) ? trim((string) $raw[$key]) : '')->first(fn (string $value): bool => $value !== '');
        $signals = [
            'utm_source' => $pick('utm_source', 'source'),
            'utm_medium' => $pick('utm_medium', 'medium'),
            'utm_campaign' => $pick('utm_campaign', 'campaign'),
            ...array_map(fn (string $key): ?string => $pick($key), array_combine(self::CLICKS, self::CLICKS)),
            'referrer' => $pick('referrer'),
        ];
        $term = $pick('utm_term', 'term');
        $content = $pick('utm_content', 'content');

        if (collect($signals)->filter()->isEmpty() && $term === null && $content === null && $pick('landing') === null) {
            return null;
        }

        [$source, $medium, $campaign] = (new CookielessCounter)->source(array_filter($signals), null);
        $click = collect(self::CLICKS)->first(fn (string $key): bool => $signals[$key] !== null) ?? (in_array($pick('click'), self::CLICKS, true) ? $pick('click') : null);
        $referrer = mb_strtolower((string) (parse_url((string) $signals['referrer'], PHP_URL_HOST) ?: (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', (string) $signals['referrer']) === 1 ? $signals['referrer'] : '')));

        return array_filter([
            'source' => mb_substr($source, 0, 80),
            'medium' => $medium === '(ninguno)' ? null : mb_substr($medium, 0, 40),
            'campaign' => $campaign === '' ? null : mb_substr($campaign, 0, 120),
            'term' => $term === null ? null : mb_substr($term, 0, 120),
            'content' => $content === null ? null : mb_substr($content, 0, 120),
            'click' => $click,
            'referrer' => $referrer === '' ? null : mb_substr($referrer, 0, 120),
            'landing' => self::landing($pick('landing')),
            'at' => self::at($pick('at')),
        ], fn (?string $value): bool => $value !== null);
    }

    private static function landing(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $path = (string) parse_url($value, PHP_URL_PATH);

        return $path === '' ? null : mb_substr($path, 0, 200);
    }

    private static function at(?string $value): string
    {
        try {
            $at = $value === null ? null : Carbon::parse($value);
        } catch (Throwable) {
            $at = null;
        }

        return ($at === null || $at->isFuture() ? Carbon::now() : $at)->utc()->toIso8601String();
    }
}
