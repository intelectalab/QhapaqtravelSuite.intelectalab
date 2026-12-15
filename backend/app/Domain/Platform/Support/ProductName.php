<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Errors\ApiException;

final class ProductName
{
    public const KEY = 'product';

    public const PLACEHOLDER = '{producto}';

    public const ASSISTANT_PLACEHOLDER = '{asistente}';

    public const DEFAULTS = ['name' => 'KipuControl', 'legal_name' => '', 'assistant' => 'Kipu'];

    public const LEGAL_SUFFIX = ' S.A.C.';

    public const LABELS = ['name' => 'Nombre comercial', 'legal_name' => 'Razón social', 'assistant' => 'Nombre del asistente'];

    private ?array $values = null;

    public static function current(): self
    {
        return app(self::class);
    }

    public static function text(string $text): string
    {
        return self::current()->fill($text);
    }

    public function values(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        $stored = array_map(fn (mixed $value): string => trim((string) $value), array_intersect_key(PlatformSettings::read(self::KEY), self::DEFAULTS));
        $values = [...self::DEFAULTS, ...$stored];

        foreach (['name', 'assistant'] as $field) {
            if ($values[$field] === '') {
                $values[$field] = self::DEFAULTS[$field];
            }
        }

        return $this->values = $values;
    }

    public function name(): string
    {
        return $this->values()['name'];
    }

    public function assistant(): string
    {
        return $this->values()['assistant'];
    }

    public function legalName(): string
    {
        $legal = $this->values()['legal_name'];

        if ($legal !== '') {
            return $legal;
        }

        $issuer = trim((string) (app(PlatformSettings::class)->issuer()['name'] ?? ''));

        return $issuer !== '' ? $issuer : $this->name().self::LEGAL_SUFFIX;
    }

    public function initials(): string
    {
        return self::initialsOf($this->name());
    }

    public static function initialsOf(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) > 1) {
            return mb_strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1));
        }

        preg_match_all('/\p{Lu}/u', $name, $capitals);
        $letters = implode('', array_slice($capitals[0], 0, 2));

        return mb_strlen($letters) === 2 ? $letters : mb_strtoupper(mb_substr(trim($name), 0, 2));
    }

    public function fill(string $text): string
    {
        return strtr($text, [self::PLACEHOLDER => $this->name(), self::ASSISTANT_PLACEHOLDER => $this->assistant()]);
    }

    public function brand(): array
    {
        return ['name' => $this->name(), 'legal_name' => $this->legalName(), 'initials' => $this->initials(), 'assistant' => $this->assistant()];
    }

    public function overview(): array
    {
        return [
            ...$this->brand(),
            'stored' => $this->values(),
            'defaults' => self::DEFAULTS,
            'legal_fallback' => $this->values()['legal_name'] === '' ? $this->legalName() : null,
        ];
    }

    public function save(array $values, PlatformUser $actor): array
    {
        $before = $this->values();
        $after = [...$before, ...array_map(fn (mixed $value): string => trim((string) $value), array_intersect_key($values, self::DEFAULTS))];
        $changed = array_values(array_filter(array_keys(self::DEFAULTS), fn (string $key): bool => $before[$key] !== $after[$key]));

        if ($changed === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        PlatformSettings::write(self::KEY, $after, (string) $actor->getKey());
        $this->values = null;
        $session = app(PlatformSession::class);

        foreach ($changed as $key) {
            $session->log(PlatformBranding::ENTITY, self::LABELS[$key], 'actualizar', $before[$key] !== '' ? $before[$key] : null, $after[$key] !== '' ? $after[$key] : null, $actor);
        }

        return $changed;
    }
}
