<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Documents\Support\AgencyLetterhead;
use App\Domain\Documents\Support\DocumentDraft;
use App\Domain\Documents\Support\PdfRenderer;
use App\Domain\Shared\Audit\AuditLogger;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

final class RoomingSheet
{
    private const STATUS = ['pendiente' => 'Pendiente', 'confirmada' => 'Confirmada', 'observada' => 'Observada'];

    public function __construct(private readonly AgencyLetterhead $letterhead, private readonly PdfRenderer $renderer, private readonly AuditLogger $audit) {}

    public function response(array $document): Response
    {
        $agency = $this->letterhead->current();
        $zone = $agency['timezone'];
        $date = fn (?string $value): ?string => $value ? Carbon::parse($value)->format('d/m/Y') : null;
        $code = (string) ($document['reservation']['code'] ?? 'rooming');
        $rooms = collect($document['rooms'])->map(fn (array $room): array => [
            'number' => $room['number'],
            'type' => $room['type'],
            'status' => self::STATUS[$room['status']] ?? (string) $room['status'],
            'guests' => collect($room['guests'])->values()->all(),
        ])->values()->all();

        $draft = new DocumentDraft('rooming_list', 'ops_rooming_list', (string) $document['id'], 'operations.rooming-list', (string) $document['title'], "rooming-{$code}-v{$document['version']}.pdf", [
            'agency' => $agency,
            'document' => ['kind' => 'Rooming list', 'reference' => "{$code} · versión {$document['version']}"],
            'list' => [
                'hotel' => $document['hotel'] ?? 'Hotel por definir',
                'city' => $document['city'] ?? null,
                'reservation' => $code,
                'trip' => $document['reservation']['title'] ?? null,
                'check_in' => $date($document['check_in'] ?? null),
                'check_out' => $date($document['check_out'] ?? null),
                'nights' => (int) ($document['nights'] ?? 0),
                'version' => (int) $document['version'],
                'sent_at' => isset($document['sent_at']) && $document['sent_at'] ? Carbon::parse((string) $document['sent_at'])->setTimezone($zone)->format('d/m/Y H:i') : null,
                'generated_at' => Carbon::now($zone)->format('d/m/Y H:i'),
            ],
            'rooms' => $rooms,
            'totals' => $document['totals'],
            'warnings' => collect($document['warnings'])->pluck('text')->filter()->values()->all(),
        ]);

        $pdf = $this->renderer->render($draft);
        $this->audit->log('Rooming list', $code, 'descargar_pdf', null, "versión {$document['version']} · {$document['totals']['rooms']} habitaciones");

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$draft->fileName}\"", 'Cache-Control' => 'private, no-store']);
    }
}
