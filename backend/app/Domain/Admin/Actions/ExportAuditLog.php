<?php

declare(strict_types=1);

namespace App\Domain\Admin\Actions;

use App\Domain\Admin\Support\AuditDirectory;
use App\Domain\Iam\Models\User;
use App\Domain\Reports\Actions\QueueRecordExport;
use App\Domain\Reports\Support\RecordExports;
use App\Domain\Reports\Support\ReportBranding;
use App\Domain\Reports\Support\ReportFile;
use App\Domain\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

final class ExportAuditLog
{
    public const MAX_ROWS = 50000;

    public const MAX_PDF_ROWS = 2000;

    public const FORMATS = ['CSV', 'XLSX', 'PDF'];

    private const COLUMNS = [
        ['key' => 'code', 'label' => 'Código', 'format' => 'text'],
        ['key' => 'at', 'label' => 'Fecha y hora', 'format' => 'datetime'],
        ['key' => 'actor', 'label' => 'Usuario', 'format' => 'text'],
        ['key' => 'role', 'label' => 'Rol', 'format' => 'text'],
        ['key' => 'entity', 'label' => 'Entidad', 'format' => 'text'],
        ['key' => 'entity_id', 'label' => 'Registro', 'format' => 'text'],
        ['key' => 'action', 'label' => 'Acción', 'format' => 'text'],
        ['key' => 'before', 'label' => 'Antes', 'format' => 'text'],
        ['key' => 'after', 'label' => 'Después', 'format' => 'text'],
        ['key' => 'critical', 'label' => 'Crítico', 'format' => 'text'],
        ['key' => 'ip', 'label' => 'IP', 'format' => 'text'],
        ['key' => 'correlation', 'label' => 'Operación', 'format' => 'text'],
    ];

    public function __construct(
        private readonly AuditDirectory $directory,
        private readonly ReportFile $files,
        private readonly TenantContext $context,
        private readonly QueueRecordExport $queue,
    ) {}

    public function __invoke(array $filters, User $actor, ?string $idempotencyKey, string $format = 'CSV'): array
    {
        $result = ($this->queue)($actor, RecordExports::AUDIT, 'Bitácora de auditoría', $filters, $format, $idempotencyKey);

        return [...$result, 'truncated' => $format === 'PDF' && ($result['rows'] ?? 0) >= self::MAX_PDF_ROWS];
    }

    public function build(array $filters, string $format): array
    {
        $limit = $format === 'PDF' ? self::MAX_PDF_ROWS : self::MAX_ROWS;
        $events = $this->directory->filtered($filters)->select($this->directory->columns())->orderByDesc('a.occurred_at')->limit($limit)->get()
            ->map(function (object $row): array {
                $event = $this->directory->row($row);

                return [...$event, 'critical' => $event['critical'] ? 'sí' : 'no'];
            });

        return [
            'content' => $this->files->make($format, $this->report($filters, $events->all()), ReportBranding::for($this->context->tenant())),
            'rows' => $events->count(),
        ];
    }

    private function report(array $filters, array $rows): array
    {
        $to = CarbonImmutable::now($this->context->timezone());
        $critical = count(array_filter($rows, fn (array $row): bool => $row['critical'] === 'sí'));

        return [
            'title' => 'Bitácora de auditoría',
            'scope' => 'tenant',
            'filters' => ['from' => $to->subDays((int) $filters['days'])->toDateString(), 'to' => $to->toDateString(), 'label' => "Últimos {$filters['days']} días", 'sede' => null],
            'kpis' => [
                ['label' => 'Eventos', 'value' => count($rows), 'format' => 'number', 'hint' => 'Con los filtros aplicados'],
                ['label' => 'Críticos', 'value' => $critical, 'format' => 'number', 'hint' => 'Acciones marcadas como críticas'],
                ['label' => 'Usuarios', 'value' => count(array_unique(array_column($rows, 'actor'))), 'format' => 'number', 'hint' => 'Personas o procesos distintos'],
            ],
            'table' => ['columns' => self::COLUMNS, 'rows' => $rows, 'totals' => null],
            'charts' => [],
        ];
    }
}
