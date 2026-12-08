<?php

declare(strict_types=1);

namespace App\Domain\Platform\Backups;

use Illuminate\Support\Facades\DB;

final class RestoreVerifier
{
    public function verify(string $connection, array $expected, ?array $expectedRls = null): array
    {
        $db = DB::connection($connection);
        $tables = collect($db->select("select c.relname as name, c.relrowsecurity as rls, exists (select 1 from information_schema.columns k where k.table_schema = 'public' and k.table_name = c.relname and k.column_name = 'tenant_id') as tenant from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = 'public' and c.relkind in ('r', 'p') and not c.relispartition"))
            ->keyBy('name');
        $differences = [];

        foreach ($expected as $table => $count) {
            if (! $tables->has($table)) {
                $differences[] = ['table' => $table, 'issue' => 'falta la tabla', 'expected' => (int) $count, 'found' => null];

                continue;
            }

            $found = (int) $db->selectOne('select count(*) as total from public."'.str_replace('"', '""', (string) $table).'"')->total;
            if ($found !== (int) $count) {
                $differences[] = ['table' => $table, 'issue' => 'filas distintas', 'expected' => (int) $count, 'found' => $found];
            }
        }

        $mustHaveRls = $expectedRls ?? $tables->filter(fn (object $table): bool => (bool) $table->tenant)->keys()->all();

        foreach ($mustHaveRls as $name) {
            $table = $tables->get($name);
            if ($table !== null && ! $table->rls) {
                $differences[] = ['table' => $name, 'issue' => 'sin RLS', 'expected' => null, 'found' => null];
            }
        }

        return [
            'ok' => $differences === [],
            'tables_checked' => count($expected),
            'rows_checked' => array_sum(array_map('intval', $expected)),
            'rls_tables' => count($mustHaveRls),
            'differences' => $differences,
        ];
    }
}
