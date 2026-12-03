<?php

declare(strict_types=1);

namespace App\Domain\Shared\Storage;

final class SignedUploadHeaders
{
    /**
     * @param  array<string, mixed>  $signed
     * @return array<string, string>
     */
    public static function from(string $mime, array $signed): array
    {
        $headers = ['Content-Type' => $mime];

        foreach ((array) ($signed['headers'] ?? []) as $name => $value) {
            $name = (string) $name;
            if (strcasecmp($name, 'host') === 0) {
                continue;
            }
            $text = is_array($value) ? implode(', ', array_map(strval(...), $value)) : (string) $value;
            if ($text !== '') {
                $headers[$name] = $text;
            }
        }

        return $headers;
    }
}
