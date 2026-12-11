<?php

declare(strict_types=1);

namespace App\Domain\Landing\Actions;

use App\Domain\Landing\Support\CrawlerPolicy;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class UpdateCrawlerPolicy
{
    public const ENTITY = 'Rastreadores de la landing';

    public function __construct(private readonly CrawlerPolicy $policy, private readonly PlatformSession $session) {}

    public function update(bool $allow, PlatformUser $actor): array
    {
        $before = $this->policy->allowsTraining();

        if ($before === $allow) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
        }

        DB::connection('pgsql_platform')->transaction(function () use ($allow, $before, $actor): void {
            $this->policy->store($allow, (string) $actor->getKey());
            $this->session->log(self::ENTITY, 'Rastreadores de entrenamiento de IA', 'actualizar', $before ? 'permitidos' : 'bloqueados', $allow ? 'permitidos' : 'bloqueados', $actor);
        });

        return $this->policy->summary();
    }
}
