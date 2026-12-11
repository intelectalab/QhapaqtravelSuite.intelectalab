<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Data\AdapterResult;

interface WhatsappMedia
{
    public const MAX_BYTES = 16 * 1024 * 1024;

    public function upload(?array $sender, string $contents, string $mime, string $fileName): AdapterResult;

    public function download(?array $sender, string $mediaId): AdapterResult;
}
