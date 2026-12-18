<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Fake;

use App\Domain\Integrations\Contracts\LeakedPasswords;

final class FakeLeakedPasswords implements LeakedPasswords
{
    public const KNOWN = ['Password2026', 'Qwerty123456', 'Peru12345678'];

    public array $checked = [];

    public function isLeaked(string $password): bool
    {
        $this->checked[] = $password;

        return in_array($password, self::KNOWN, true);
    }
}
