<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Iam\Support\ReadablePassword;
use App\Domain\Platform\Actions\PlatformSession;
use App\Domain\Platform\Models\PlatformUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateSuperAdmin extends Command
{
    protected $signature = 'consola:super-admin
        {correo : Correo con el que entrará a la consola}
        {nombre : Nombre que verá el equipo}
        {--sin-codigo : Entra solo con correo y contraseña, sin el código de verificación}
        {--con-codigo : Quita la excepción y vuelve a pedirle el código}';

    protected $description = 'Crea un Super Admin activo con una contraseña generada, o cambia la excepción del código de uno existente. La contraseña solo se muestra una vez.';

    public function handle(PlatformSession $session): int
    {
        $email = Str::lower(trim((string) $this->argument('correo')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('El correo no es válido.');

            return self::FAILURE;
        }

        if ($this->option('sin-codigo') && $this->option('con-codigo')) {
            $this->error('Usa --sin-codigo o --con-codigo, no los dos.');

            return self::FAILURE;
        }

        $existing = PlatformUser::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($existing !== null) {
            return $this->changeExemption($existing, $session);
        }

        $password = ReadablePassword::make();
        $exempt = (bool) $this->option('sin-codigo');

        DB::connection('pgsql_platform')->transaction(function () use ($email, $password, $exempt, $session): void {
            PlatformUser::query()->create([
                'name' => trim((string) $this->argument('nombre')),
                'email' => $email,
                'password' => $password,
                'role' => PlatformUser::SUPER_ADMIN,
                'status' => 'activo',
                'mfa_exempt' => $exempt,
            ]);
            $session->log('Usuario de consola', $email, 'crear', after: 'Super Admin · '.($exempt ? 'sin código' : 'con código').' · desde el servidor');
        });

        $this->table(['Correo', 'Contraseña', 'Código'], [[$email, $password, $exempt ? 'No lo pide' : 'Lo configura en su primer ingreso']]);
        $this->warn('Guarda la contraseña ahora: no se vuelve a mostrar.');

        return self::SUCCESS;
    }

    private function changeExemption(PlatformUser $user, PlatformSession $session): int
    {
        if (! $this->option('sin-codigo') && ! $this->option('con-codigo')) {
            $this->error('Ese correo ya tiene una cuenta en la consola.');

            return self::FAILURE;
        }

        $exempt = (bool) $this->option('sin-codigo');
        $user->forceFill(['mfa_exempt' => $exempt])->save();
        $session->log('Usuario de consola', (string) $user->email, $exempt ? 'quitar_codigo' : 'exigir_codigo', $exempt ? 'con código' : 'sin código', ($exempt ? 'sin código' : 'con código').' · desde el servidor');
        $this->info($exempt ? 'Listo: la cuenta entra sin código.' : 'Listo: la cuenta vuelve a pedir el código.');

        return self::SUCCESS;
    }
}
