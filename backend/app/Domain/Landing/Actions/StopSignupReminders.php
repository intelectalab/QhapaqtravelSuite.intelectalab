<?php

declare(strict_types=1);

namespace App\Domain\Landing\Actions;

use App\Domain\Landing\Support\SignupState;
use App\Domain\Platform\Actions\PlatformSession;
use Illuminate\Support\Facades\DB;

final class StopSignupReminders
{
    public function __construct(private readonly SignupState $state, private readonly PlatformSession $session) {}

    public function __invoke(string $token): void
    {
        DB::connection('pgsql_platform')->transaction(function () use ($token): void {
            [$tenant, $signup] = $this->state->find($token, true);

            if (isset($signup['recovery']['stopped_at'])) {
                return;
            }

            $this->state->put((string) $tenant->id, [...$signup, 'recovery' => [...(array) ($signup['recovery'] ?? []), 'stopped_at' => now()->toIso8601String()]]);
            $this->session->log('Alta landing', $tenant->code, 'recordatorios_detenidos', null, 'La persona pidió no recibir más recordatorios de su registro');
        });
    }
}
