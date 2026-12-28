<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Booking\Support\PassengerDocument;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Reports\Support\ReportBranding;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

final class TenantDataExport
{
    public const REPORT_KEY = 'datos_agencia';

    public const MAX_ROWS = 1000000;

    public const LABELS = [
        'crm_clients' => 'Clientes',
        'crm_leads' => 'Consultas',
        'crm_opportunities' => 'Oportunidades',
        'quote_quotes' => 'Cotizaciones',
        'booking_reservations' => 'Reservas',
        'booking_reservation_services' => 'Servicios reservados',
        'booking_passengers' => 'Pasajeros',
        'ops_orders' => 'Órdenes de operación',
        'ops_vouchers' => 'Vouchers',
        'fin_receivables' => 'Cuentas por cobrar',
        'fin_payments' => 'Pagos',
        'fin_payables' => 'Cuentas por pagar',
        'fin_invoices' => 'Comprobantes',
        'catalog_products' => 'Productos',
        'catalog_rates' => 'Tarifas',
        'catalog_providers' => 'Proveedores',
        'audit_events' => 'Auditoría',
    ];

    public const EXCLUDED = ['jobs', 'failed_jobs', 'job_batches', 'sessions', 'personal_access_tokens', 'cache', 'cache_locks', 'report_exports', 'tenant_backups', 'integration_vault_secrets', 'tenants'];

    public const EXCLUDED_PREFIXES = ['sys_', 'zz_', 'platform_'];

    private const SEALED = ['booking_passengers' => ['doc_number'], 'ops_travel_doc_items' => ['doc_number'], 'crm_corporate_travelers' => ['doc_number']];

    private const HIDDEN = ['tenant_id', 'password', 'remember_token', 'lock_version', 'search_vector'];

    private const HIDDEN_PATTERNS = ['token', 'hash', 'secret', 'encrypted', 'cipher', 'password', 'api_key', 'private_key'];

    public function __construct(private readonly TenantContext $context) {}

    public function build(): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tdx');
        $result = $this->writeTo($path);
        $content = (string) file_get_contents($path);
        @unlink($path);

        return ['content' => $content, ...$result];
    }

    public function writeTo(string $path, ?string $connection = null, ?string $tenantId = null): array
    {
        $tenantId ??= $this->context->idOrFail();
        $db = DB::connection($connection);
        $tenant = Tenant::on('pgsql_platform')->find($tenantId);
        $agency = $tenant === null ? ['name' => 'Agencia', 'brand' => '#1F4E79'] : ReportBranding::for($tenant);
        $timezone = (string) ($tenant->timezone ?? 'America/Lima');
        $writer = new Writer;
        $writer->openToFile($path);
        $header = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor(ltrim(strtoupper((string) $agency['brand']), '#'));
        $counts = [];
        $summary = [];
        $names = [];

        $writer->getCurrentSheet()->setName('Resumen');
        $writer->addRow(Row::fromValuesWithStyle(["{$agency['name']} · Respaldo completo de datos"], (new Style)->withFontBold(true)->withFontSize(14)));
        $writer->addRow(Row::fromValues(['Generado el '.now($timezone)->format('d/m/Y H:i')]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(['Hoja', 'Tabla', 'Registros'], $header));

        foreach ($this->datasets($db) as $table) {
            $columns = $this->columns($db, $table);

            if ($columns === []) {
                continue;
            }

            $sheet = $this->sheetName($table, $names);
            $writer->addNewSheetAndMakeItCurrent()->setName($sheet);
            $writer->addRow(Row::fromValuesWithStyle($columns, $header));
            $count = 0;

            $db->table($table)->where('tenant_id', $tenantId)->orderBy($this->orderColumn($db, $table))->limit(self::MAX_ROWS)->select($columns)
                ->chunk(1000, function ($rows) use ($writer, $columns, $table, &$count): void {
                    foreach ($rows as $row) {
                        $writer->addRow(Row::fromValues(array_map(fn (string $column): string|int|float => $this->value($this->readable($table, $column, $row->{$column})), $columns)));
                        $count++;
                    }
                });

            $counts[$table] = $count;
            $summary[] = [$sheet, $table, $count];
        }

        $writer->setCurrentSheet($writer->getSheets()[0]);

        foreach ($summary as $line) {
            $writer->addRow(Row::fromValues($line));
        }

        $writer->close();

        return ['rows' => array_sum($counts), 'counts' => $counts];
    }

    public function datasets(?ConnectionInterface $db = null): array
    {
        $db ??= DB::connection();

        return $db->table('information_schema.columns as c')
            ->join('information_schema.tables as t', fn ($join) => $join->on('t.table_name', '=', 'c.table_name')->on('t.table_schema', '=', 'c.table_schema'))
            ->where('c.table_schema', 'public')->where('c.column_name', 'tenant_id')->where('t.table_type', 'BASE TABLE')
            ->whereNotIn('c.table_name', self::EXCLUDED)
            ->whereRaw('not exists (select 1 from pg_inherits i join pg_class k on k.oid = i.inhrelid where k.relname = c.table_name)')
            ->orderBy('c.table_name')->pluck('c.table_name')
            ->reject(fn (string $table): bool => collect(self::EXCLUDED_PREFIXES)->contains(fn (string $prefix): bool => str_starts_with($table, $prefix)) || str_ends_with($table, '_tokens'))
            ->sortBy(fn (string $table): string => (isset(self::LABELS[$table]) ? '0' : '1').$table)
            ->values()->all();
    }

    private function sheetName(string $table, array &$names): string
    {
        $base = mb_substr(self::LABELS[$table] ?? $table, 0, 31);
        $name = $base;

        for ($i = 2; isset($names[mb_strtolower($name)]); $i++) {
            $name = mb_substr($base, 0, 28).' '.$i;
        }

        $names[mb_strtolower($name)] = true;

        return $name;
    }

    private function orderColumn(ConnectionInterface $db, string $table): string
    {
        return in_array('id', $this->allColumns($db, $table), true) ? 'id' : $this->allColumns($db, $table)[0];
    }

    private function columns(ConnectionInterface $db, string $table): array
    {
        return array_values(array_filter($this->allColumns($db, $table), fn (string $column): bool => ! in_array($column, self::HIDDEN, true)
            && collect(self::HIDDEN_PATTERNS)->every(fn (string $pattern): bool => ! str_contains($column, $pattern))));
    }

    private function allColumns(ConnectionInterface $db, string $table): array
    {
        static $cache = [];
        $key = spl_object_id($db).':'.$table;

        return $cache[$key] ??= $db->table('information_schema.columns')->where('table_schema', 'public')->where('table_name', $table)->orderBy('ordinal_position')->pluck('column_name')->all();
    }

    private function readable(string $table, string $column, mixed $value): mixed
    {
        return in_array($column, self::SEALED[$table] ?? [], true) ? PassengerDocument::open($value) : $value;
    }

    private function value(mixed $value): string|int|float
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'sí' : 'no',
            is_int($value), is_float($value) => $value,
            default => mb_substr((string) $value, 0, 32000),
        };
    }
}
