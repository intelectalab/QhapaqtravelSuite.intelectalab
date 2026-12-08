<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use App\Domain\Platform\Support\BackupSettings;
use Carbon\CarbonImmutable;

final class BackupHealth
{
    public const DAILY_HOURS = 26;

    public const TEST_DAYS = 90;

    public const SILENT = ['sin_destino'];

    public function __construct(
        private readonly PlatformBackupDirectory $directory,
        private readonly PitrStatus $pitr,
        private readonly BackupSettings $settings,
    ) {}

    public function issues(): array
    {
        return array_values(array_filter([
            $this->daily(),
            $this->upload(),
            $this->continuous(),
            $this->destination(),
            $this->encryption(),
            $this->restoreTest(),
        ]));
    }

    private function daily(): ?array
    {
        $last = $this->directory->lastDaily();
        $ok = $this->directory->lastOkDaily();

        if ($last !== null && $last['status'] === 'fallido') {
            return $this->issue('diaria_vieja', 'error', 'La copia diaria falló', 'La última copia del '.$this->date($last['started_at']).' terminó con error: '.($last['error'] ?: 'sin detalle').'.');
        }

        if ($ok === null) {
            return $this->issue('diaria_vieja', 'error', 'La copia diaria no se hizo', 'Todavía no hay ninguna copia diaria correcta de la plataforma.');
        }

        if (CarbonImmutable::parse((string) $ok['finished_at'])->lessThan(now()->subHours(self::DAILY_HOURS))) {
            return $this->issue('diaria_vieja', 'error', 'La copia diaria no se hizo', 'La última copia correcta es del '.$this->date($ok['finished_at']).', hace más de '.self::DAILY_HOURS.' horas.');
        }

        return null;
    }

    private function upload(): ?array
    {
        $last = $this->directory->lastDaily();

        if ($last === null || $last['remote_status'] !== 'fallido' || $last['status'] !== 'ok' || $this->settings->type() === 'none') {
            return null;
        }

        return $this->issue('subida_fallida', 'error', 'La copia no salió del servidor', 'La copia del '.$this->date($last['finished_at']).' quedó solo en el servidor: '.($last['remote_error'] ?: 'el destino externo no respondió').'.');
    }

    private function continuous(): ?array
    {
        $status = $this->pitr->read();

        if (! $status['stale']) {
            return null;
        }

        $detail = match (true) {
            $status['last_archived_at'] === null => (string) $status['message'],
            $status['last_failed_at'] !== null && $status['last_failed_at'] > $status['last_archived_at'] => 'El último envío falló el '.$this->date($status['last_failed_at']).'. El último envío correcto fue el '.$this->date($status['last_archived_at']).'.',
            default => 'No envía cambios desde el '.$this->date($status['last_archived_at']).'.',
        };

        return $this->issue('pitr_detenida', 'error', 'La copia continua está detenida', $detail);
    }

    private function destination(): ?array
    {
        if ($this->settings->type() !== 'none') {
            return null;
        }

        return $this->issue('sin_destino', 'aviso', 'Las copias no salen del servidor', 'No hay un destino externo configurado: si el servidor se pierde, se pierden también las copias.');
    }

    private function encryption(): ?array
    {
        if ($this->settings->type() === 'none' || $this->settings->publicKey() !== null) {
            return null;
        }

        return $this->issue('sin_cifrado', 'error', 'Las copias salen sin cifrar', 'Hay destino externo pero no se generaron las claves de cifrado: las copias diarias salen legibles.');
    }

    private function restoreTest(): ?array
    {
        $test = $this->directory->lastTest();

        if ($test === null) {
            return $this->issue('prueba_vieja', 'aviso', 'Nunca se probó restaurar', 'Ninguna copia se restauró de prueba todavía: no hay evidencia de que se puedan abrir.');
        }

        if ($test['status'] === 'fallido') {
            return $this->issue('prueba_vieja', 'error', 'La prueba de restauración falló', 'La prueba del '.$this->date($test['started_at']).' no pudo restaurar la copia: '.($test['error'] ?: 'sin detalle').'.');
        }

        if (CarbonImmutable::parse((string) $test['finished_at'])->lessThan(now()->subDays(self::TEST_DAYS))) {
            return $this->issue('prueba_vieja', 'aviso', 'La prueba de restauración es antigua', 'La última prueba correcta es del '.$this->date($test['finished_at']).', hace más de '.self::TEST_DAYS.' días.');
        }

        return null;
    }

    private function issue(string $code, string $severity, string $title, string $detail): array
    {
        return ['code' => $code, 'severity' => $severity, 'title' => $title, 'detail' => $detail];
    }

    private function date(mixed $value): string
    {
        return CarbonImmutable::parse((string) $value)->timezone('America/Lima')->format('d/m/Y H:i');
    }
}
