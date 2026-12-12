<?php

declare(strict_types=1);

namespace App\Domain\Platform\Support;

use Symfony\Component\Mime\Email;

final class MailSenderName
{
    public const KEY = 'mail_sender';

    public const HEADER = 'X-Kipu-Agency';

    public const MODES = [
        'agencia_via' => 'Nombre de la agencia vía {producto}',
        'plataforma' => '{producto}',
    ];

    public const DEFAULT = 'agencia_via';

    public function mode(): string
    {
        $mode = (string) (PlatformSettings::read(self::KEY)['mode'] ?? self::DEFAULT);

        return array_key_exists($mode, self::MODES) ? $mode : self::DEFAULT;
    }

    public function overview(): array
    {
        $raw = PlatformSettings::read(self::KEY);

        return [
            'mode' => $this->mode(),
            'modes' => collect(self::MODES)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => ProductName::text($label), 'example' => $this->name($value, ProductName::current()->name(), 'Andes Horizonte')])->values()->all(),
            'updated_at' => $raw['updated_at'] ?? null,
        ];
    }

    public function name(string $mode, string $platform, ?string $agency): string
    {
        $platform = trim($platform) !== '' ? trim($platform) : ProductName::current()->name();
        $agency = trim((string) $agency);

        return $mode === 'agencia_via' && $agency !== '' ? mb_substr($agency.' vía '.$platform, 0, 120) : $platform;
    }

    public static function agencyOf(Email $message): ?string
    {
        $header = $message->getHeaders()->get(self::HEADER);

        if ($header === null) {
            return null;
        }

        $message->getHeaders()->remove(self::HEADER);
        $body = $header->getBody();
        $value = is_string($body) ? trim($body) : '';

        return $value === '' ? null : $value;
    }
}
