<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Landing\Support\SignupState;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Mail\QueuedMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RecoverAbandonedSignups extends PlatformJob
{
    public const QUEUE = 'notifications';

    private const FIRST_HOURS = 1;

    private const SECOND_HOURS = 24;

    private const LAST_HOURS = 48;

    protected function run(): string
    {
        $db = DB::connection('pgsql_platform');
        $ids = $db->table('tenants')
            ->where('status', 'suspendido')
            ->whereRaw("settings->'signup'->>'state' in ('pago_pendiente', 'fallida')")
            ->whereRaw("coalesce((settings->'signup'->>'marketing_consent')::boolean, false)")
            ->whereRaw("settings->'signup'->'recovery'->>'stopped_at' is null")
            ->whereRaw("settings->'signup'->'recovery'->>'24h' is null")
            ->where('created_at', '<=', now()->subHours(self::FIRST_HOURS))
            ->where('created_at', '>', now()->subHours(self::LAST_HOURS))
            ->orderBy('created_at')->pluck('id');
        $sent = 0;

        foreach ($ids as $id) {
            $sent += $this->remind((string) $id) ? 1 : 0;
        }

        return $sent === 0 ? 'Sin registros por retomar' : self::plural($sent, 'recordatorio enviado', 'recordatorios enviados');
    }

    private function remind(string $id): bool
    {
        $mail = DB::connection('pgsql_platform')->transaction(function () use ($id): ?array {
            $db = DB::connection('pgsql_platform');
            $tenant = $db->table('tenants')->where('id', $id)->lock('for no key update')->first();
            $signup = $tenant === null ? [] : (array) (json_decode((string) $tenant->settings, true)['signup'] ?? []);
            $recovery = (array) ($signup['recovery'] ?? []);
            $age = isset($signup['created_at']) ? Carbon::parse($signup['created_at'])->diffInHours(now()) : 0;
            $step = $age >= self::SECOND_HOURS ? '24h' : '1h';

            if ($tenant === null || $tenant->status !== 'suspendido' || ! in_array($signup['state'] ?? null, ['pago_pendiente', 'fallida'], true) || isset($recovery[$step]) || isset($recovery['stopped_at']) || $this->paying($signup)) {
                return null;
            }

            app(SignupState::class)->put($id, [...$signup, 'recovery' => [...$recovery, $step => now()->toIso8601String()]]);
            app(PlatformSession::class)->log('Alta landing', $tenant->code, 'recordatorio_enviado', null, $step === '1h' ? 'Primer recordatorio, 1 hora' : 'Segundo recordatorio, 24 horas');
            $name = $db->table('iam_users')->where('tenant_id', $id)->whereRaw('lower(email) = lower(?)', [$tenant->admin_email])->value('name');
            $plan = $db->table('plans')->where('code', $signup['plan'] ?? '')->value('name');

            return [(string) $tenant->admin_email, $name, $step, $this->body($tenant, $signup, $step, $name, $plan)];
        });

        if ($mail === null) {
            return false;
        }

        [$email, $name, $step, $body] = $mail;
        app(QueuedMail::class)->send($email, $name, ProductName::text($step === '1h' ? 'Tu registro en {producto} está casi listo' : 'Tu registro en {producto} sigue guardado'), $body);

        return true;
    }

    private function paying(array $signup): bool
    {
        $expires = $signup['payment']['expires_at'] ?? null;

        return $expires !== null && Carbon::parse($expires)->isFuture();
    }

    private function body(object $tenant, array $signup, string $step, ?string $name, ?string $plan): string
    {
        $link = rtrim((string) config('app.frontend_url'), '/').'/software/bienvenido/'.SignupState::recoveryToken((string) $tenant->id, (string) $tenant->code, $signup);
        $cycle = ($signup['cycle'] ?? null) === 'anual' ? 'pago anual' : 'pago mensual';
        $total = $signup['totals']['total'] ?? null;

        return implode("\n", array_filter([
            'Hola'.($name === null ? '' : " {$name}").':',
            '',
            ProductName::text($step === '1h' ? "Creaste la cuenta de {$tenant->commercial_name} en {producto} y solo falta el pago del primer periodo para activarla." : "La cuenta de {$tenant->commercial_name} en {producto} todavía no está activa. Guardamos lo que elegiste para que no empieces de nuevo."),
            '',
            'Plan: '.($plan ?? (string) ($signup['plan'] ?? '')).", {$cycle}",
            filled($signup['coupon'] ?? null) ? "Cupón: {$signup['coupon']}" : null,
            $total === null ? null : 'Total: S/ '.number_format((float) $total, 2).' con IGV',
            '',
            "Retoma tu registro aquí: {$link}",
            '',
            $step === '1h' ? 'Si no lo completas, te escribiremos una vez más mañana. Puedes evitarlo desde esa misma página.' : 'Este es el último recordatorio que te enviamos.',
            '',
            ProductName::text('{producto}'),
        ], fn (?string $line): bool => $line !== null));
    }
}
