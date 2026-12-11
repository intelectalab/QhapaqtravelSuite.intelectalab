<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Crm\Support\ClaimBookSealer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SealClaimBook extends Command
{
    protected $signature = 'reclamaciones:cifrar
        {--connection=pgsql_owner : Conexión con permiso para leer todas las agencias}';

    protected $description = 'Cifra el historial y el correo de respuesta de las hojas del Libro de Reclamaciones y enmascara los correos en sus auditorías antiguas. Se puede correr varias veces.';

    public function handle(ClaimBookSealer $sealer): int
    {
        $db = DB::connection((string) $this->option('connection'));
        $counts = $db->transaction(fn (): array => $sealer->run($db));

        $this->table(['Dato', 'Filas tratadas'], [
            ['Historial de las hojas (cifrado)', $counts['events']],
            ['Correo de la respuesta (cifrado)', $counts['responses']],
            ['Auditorías con correo (enmascarado)', $counts['audits']],
        ]);

        return self::SUCCESS;
    }
}
