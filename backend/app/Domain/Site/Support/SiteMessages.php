<?php

declare(strict_types=1);

namespace App\Domain\Site\Support;

use Illuminate\Http\JsonResponse;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class SiteMessages
{
    private const KEYS = ['message', 'status_label', 'adelanto_unavailable', 'split_hint', 'concept'];

    private ?array $dictionary = null;

    public function __construct(private readonly SiteLocale $locale) {}

    public function translate(Response $response): Response
    {
        if (! $response instanceof JsonResponse || ! $this->locale->translated()) {
            return $response;
        }

        return $response->setData($this->walk($response->getData(), false));
    }

    public function text(string $spanish): string
    {
        $dictionary = $this->dictionary();

        if (isset($dictionary['messages'][$spanish])) {
            return (string) $dictionary['messages'][$spanish];
        }

        foreach ($dictionary['patterns'] as $pattern => $english) {
            if (preg_match((string) $pattern, $spanish) === 1) {
                return (string) preg_replace((string) $pattern, (string) $english, $spanish);
            }
        }

        return $spanish;
    }

    private function walk(mixed $node, bool $errors): mixed
    {
        if (! is_array($node) && ! $node instanceof stdClass) {
            return $node;
        }

        foreach ($node as $key => $value) {
            $inErrors = $errors || $key === 'errors';
            $next = is_string($value) && ($inErrors || in_array($key, self::KEYS, true)) ? $this->text($value) : $this->walk($value, $inErrors);

            if (is_array($node)) {
                $node[$key] = $next;
            } else {
                $node->{$key} = $next;
            }
        }

        return $node;
    }

    private function dictionary(): array
    {
        if ($this->dictionary === null) {
            $loaded = trans('sitio', [], 'en');
            $loaded = is_array($loaded) ? $loaded : [];
            $this->dictionary = ['messages' => (array) ($loaded['messages'] ?? []), 'patterns' => (array) ($loaded['patterns'] ?? [])];
        }

        return $this->dictionary;
    }
}
