<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Booking\Support\PassengerDocument;
use App\Domain\Inbox\Support\MessageCipher;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class CheckEncryptedData extends Command
{
    private const PAYLOAD = 'eyJpdiI6[A-Za-z0-9+/=]+';

    private const ATTACHMENTS = 'collab_message_attachments';

    protected $signature = 'cifrado:revisar
        {--recifrar : Vuelve a cifrar con la clave actual lo que hoy solo se lee con una clave anterior}
        {--tabla=* : Limita la revisión a estas tablas}
        {--connection=pgsql_owner : Conexión con permiso para leer todas las tablas}
        {--sin-archivos : No revisa los archivos adjuntos cifrados del almacenamiento}';

    protected $description = 'Revisa que todos los datos cifrados de la base y los adjuntos cifrados del almacenamiento se puedan leer con la clave actual de la aplicación';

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
                $this->writable($db, $column->table_name, fn () => $previous->each(fn (string $payload) => $db->update(
                    "update {$table} set {$field} = replace({$field}::text, ?, ?)::{$column->data_type} where {$field}::text like ?",
                    [$payload, Crypt::encryptString(Crypt::decryptString($payload)), '%'.$payload.'%'],
                )));
            } else {
                $pending += $previous->count();
            }

            $unreadable += $bad->count();
            $rows[] = [$column->table_name.'.'.$column->column_name, $values->count() - $bad->count(), $previous->count(), $bad->count()];
        }

        if ($this->option('recifrar')) {
            $this->refreshFingerprints($db);
        }

        if ($this->checksFiles()) {
            [$readable, $previous, $bad, $missing] = $this->files($db, $current);
            $pending += $this->option('recifrar') ? 0 : $previous;
            $unreadable += $bad;

            if ($readable + $previous + $bad + $missing > 0) {
                $rows[] = ['Archivos adjuntos de mensajes'.($missing > 0 ? " ({$missing} sin archivo)" : ''), $readable + $previous, $previous, $bad];
            }
        }

        if ($rows === []) {
            $this->info('No hay datos cifrados en la base ni adjuntos cifrados.');

            return self::SUCCESS;
        }

        $this->table(['Tabla y columna', 'Legibles', 'Con clave anterior', 'Ilegibles'], $rows);

        if ($unreadable > 0) {
            $this->error("{$unreadable} valores o archivos cifrados no se pueden leer con ninguna clave. Si la clave cambió, pon la anterior en APP_PREVIOUS_KEYS.");

            return self::FAILURE;
        }

        if ($pending > 0) {
            $this->warn("{$pending} valores o archivos se leen solo con una clave anterior. Corre cifrado:revisar --recifrar para pasarlos a la clave actual.");

            return self::SUCCESS;
        }

        $this->info($this->option('recifrar') ? 'Todos los datos cifrados quedaron con la clave actual.'.((array) $this->option('tabla') === [] && $this->checksFiles() ? ' Ya puedes retirar APP_PREVIOUS_KEYS.' : '') : 'Todos los datos cifrados se leen con la clave actual.');

        return self::SUCCESS;
    }

    private function refreshFingerprints(Connection $db): void
    {
        $db->table('crm_corporate_travelers')->whereNotNull('doc_number')->select(['id', 'tenant_id', 'doc_type', 'doc_number', 'doc_hash'])->chunkById(500, function (Collection $rows) use ($db): void {
            foreach ($rows as $row) {
                $hash = PassengerDocument::fingerprint((string) $row->tenant_id, $row->doc_type, $row->doc_number);

                if ($hash !== null && $hash !== $row->doc_hash) {
                    $db->table('crm_corporate_travelers')->where('id', $row->id)->update(['doc_hash' => $hash]);
                }
            }
        });
    }

    private function writable(Connection $db, string $table, Closure $work): void
    {
        $trigger = "trg_{$table}_append_only";
        $locked = $db->table('pg_trigger')->where('tgname', $trigger)->where('tgenabled', '<>', 'D')->exists();

        if ($locked) {
            $db->statement("alter table {$db->getQueryGrammar()->wrapTable($table)} disable trigger {$trigger}");
        }

        try {
            $work();
        } finally {
            if ($locked) {
                $db->statement("alter table {$db->getQueryGrammar()->wrapTable($table)} enable trigger {$trigger}");
            }
        }
    }

    private function checksFiles(): bool
    {
        $tables = (array) $this->option('tabla');

        return ! $this->option('sin-archivos') && ($tables === [] || in_array(self::ATTACHMENTS, $tables, true));
    }

    private function files(Connection $db, Encrypter $current): array
    {
        $disk = Storage::disk((string) config('filesystems.default'));
        $counts = [0, 0, 0, 0];

        $db->table(self::ATTACHMENTS)->whereNotNull('storage_path')->orderBy('id')->select(['id', 'storage_path'])->chunk(200, function (Collection $files) use ($disk, $current, &$counts): void {
            foreach ($files as $file) {
                $path = (string) $file->storage_path;

                if (! $disk->exists($path)) {
                    $counts[3]++;

                    continue;
                }

                $contents = (string) $disk->get($path);

                if (! MessageCipher::fileSealed($contents)) {
                    continue;
                }

                $payload = substr($contents, strlen(MessageCipher::FILE_PREFIX));

                if ($this->readable($current, $payload)) {
                    $counts[0]++;
                } elseif ($this->readable(Crypt::getFacadeRoot(), $payload)) {
                    $counts[1]++;

                    if ($this->option('recifrar')) {
                        $disk->put($path, MessageCipher::FILE_PREFIX.$current->encryptString(Crypt::decryptString($payload)));
                    }
                } else {
                    $counts[2]++;
                }
            }
        });

        return $counts;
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
