<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\QuotaBrakeExemptions;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class UpdateQuotaBrakeExemptions
{
    public const ENTITY = 'Freno de avisos al 100 %';

    public function __construct(private readonly PlatformSession $session) {}

    public function update(array $exempt, PlatformUser $actor): array
    {
        $before = QuotaBrakeExemptions::enabled();
        $exempt = array_values(array_intersect(array_keys(QuotaBrakeExemptions::CATALOG), $exempt));
        $changes = array_filter(array_keys(QuotaBrakeExemptions::CATALOG), fn (string $key): bool => in_array($key, $before, true) !== in_array($key, $exempt, true));

        if ($changes === []) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($exempt, $before, $changes, $actor): void {
            QuotaBrakeExemptions::store($exempt, (string) $actor->getKey());

            foreach ($changes as $key) {
                $this->session->log(self::ENTITY, QuotaBrakeExemptions::CATALOG[$key]['label'], 'actualizar', in_array($key, $before, true) ? 'sale siempre' : 'se frena', in_array($key, $exempt, true) ? 'sale siempre' : 'se frena', $actor);
            }
        });

        return ['exemptions' => QuotaBrakeExemptions::summary()];
    }
}
