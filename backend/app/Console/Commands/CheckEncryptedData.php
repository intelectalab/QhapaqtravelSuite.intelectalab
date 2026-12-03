<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CheckEncryptedData extends Command
{
    private const PAYLOAD = 'eyJpdiI6[A-Za-z0-9+/=]+';

    protected $signature = 'cifrado:revisar
        {--recifrar : Vuelve a cifrar con la clave actual lo que hoy solo se lee con una clave anterior}
        {--tabla=* : Limita la revisión a estas tablas}
        {--connection=pgsql_owner : Conexión con permiso para leer todas las tablas}';

    protected $description = 'Revisa que todos los datos cifrados de la base se puedan leer con la clave actual de la aplicación';

    public function handle(): int
    {
        $db = DB::connection((string) $this->option('connection'));
        $current = new Encrypter($this->key((string) config('app.key')), (string) config('app.cipher'));
        $rows = [];
        $unreadable = 0;
        $pending = 0;

        foreach ($this->columns($db) as $column) {
            $table = $db->getQueryGrammar()->wrapTable($column->table_name);
            $field = $db->getQueryGrammar()->wrap($column->column_name);
            $values = $this->payloads($db, $table, $field);

            if ($values->isEmpty()) {
                continue;
            }

            $bad = $values->reject(fn (string $payload): bool => $this->readable(Crypt::getFacadeRoot(), $payload));
            $previous = $values->diff($bad)->reject(fn (string $payload): bool => $this->readable($current, $payload));

            if ($this->option('recifrar')) {
                $previous->each(fn (string $payload) => $db->update(
                    "update {$table} set {$field} = replace({$field}::text, ?, ?)::{$column->data_type} where {$field}::text like ?",
                    [$payload, Crypt::encryptString(Crypt::decryptString($payload)), '%'.$payload.'%'],
                ));
            } else {
                $pending += $previous->count();
            }

            $unreadable += $bad->count();
            $rows[] = [$column->table_name.'.'.$column->column_name, $values->count() - $bad->count(), $previous->count(), $bad->count()];
        }

        if ($rows === []) {
            $this->info('No hay datos cifrados en la base.');

            return self::SUCCESS;
        }

        $this->table(['Tabla y columna', 'Legibles', 'Con clave anterior', 'Ilegibles'], $rows);

        if ($unreadable > 0) {
            $this->error("{$unreadable} valores cifrados no se pueden leer con ninguna clave. Si la clave cambió, pon la anterior en APP_PREVIOUS_KEYS.");

            return self::FAILURE;
        }

        if ($pending > 0) {
            $this->warn("{$pending} valores se leen solo con una clave anterior. Corre cifrado:revisar --recifrar para pasarlos a la clave actual.");

            return self::SUCCESS;
        }

        $this->info($this->option('recifrar') ? 'Todos los datos cifrados quedaron con la clave actual.' : 'Todos los datos cifrados se leen con la clave actual.');

        return self::SUCCESS;
    }

    private function columns(Connection $db): array
    {
        $tables = (array) $this->option('tabla');

        return $db->table('information_schema.columns')
            ->whereRaw('table_schema = current_schema()')
            ->whereIn('data_type', ['text', 'character varying', 'json', 'jsonb'])
            ->when($tables !== [], fn ($query) => $query->whereIn('table_name', $tables))
            ->orderBy('table_name')
            ->orderBy('column_name')
            ->get(['table_name', 'column_name', 'data_type'])
            ->all();
    }

    private function payloads(Connection $db, string $table, string $field): Collection
    {
        return collect($db->select("select distinct (regexp_matches({$field}::text, ?, 'g'))[1] as payload from {$table} where {$field}::text like '%eyJpdiI6%'", [self::PAYLOAD]))
            ->map(fn (object $row): string => (string) $row->payload)
            ->values();
    }

    private function readable(Encrypter $encrypter, string $payload): bool
    {
        try {
            $encrypter->decryptString($payload);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    private function key(string $key): string
    {
        return Str::startsWith($key, 'base64:') ? (string) base64_decode(Str::after($key, 'base64:'), true) : $key;
    }
}
