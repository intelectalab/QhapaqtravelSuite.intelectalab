<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Inbox\Support\MessageCipher;
use App\Domain\Reports\Support\ReportBranding;
use App\Domain\Reports\Support\ReportFile;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

final class ClientDataPackage
{
    public const MESSAGE_LIMIT = 2000;

    private const CLIENT_FIELDS = [
        'code' => 'Código',
        'kind' => 'Tipo',
        'name' => 'Nombre',
        'doc_type' => 'Tipo de documento',
        'doc_number' => 'Número de documento',
        'email' => 'Correo',
        'phone' => 'Teléfono',
        'country' => 'País',
        'city' => 'Ciudad',
        'birth_date' => 'Fecha de nacimiento',
        'segment_code' => 'Segmento',
        'created_at' => 'Cliente desde',
    ];

    public function __construct(private readonly ReportFile $files, private readonly TenantContext $context) {}

    public function data(object $client): array
    {
        $reservations = DB::table('booking_reservations')->where('client_id', $client->id)->whereNull('deleted_at')->orderBy('created_at')
            ->get(['id', 'code', 'title', 'status', 'channel', 'travel_from', 'travel_to', 'currency', 'total_amount', 'created_at']);
        $quotes = DB::table('quote_quotes')->where('client_id', $client->id)->whereNull('deleted_at')->orderBy('created_at')
            ->get(['id', 'code', 'title', 'status', 'travel_from', 'travel_to', 'currency', 'pax_adt', 'pax_chd', 'pax_inf', 'created_at']);
        $payments = $reservations->isEmpty() ? collect() : DB::table('fin_payments as p')->join('booking_reservations as r', 'r.id', '=', 'p.reservation_id')
            ->whereIn('p.reservation_id', $reservations->pluck('id')->all())->orderBy('p.paid_on')
            ->get(['p.code', 'r.code as reservation', 'p.kind', 'p.method', 'p.amount', 'p.currency', 'p.paid_on', 'p.status', 'p.reference']);
        $conversations = DB::table('collab_conversations')->where('client_id', $client->id)->orderBy('created_at')->get(['id', 'code', 'channel', 'subject', 'status', 'created_at']);
        $messages = $conversations->isEmpty() ? collect([]) : DB::table('collab_messages')->whereIn('conversation_id', $conversations->pluck('id')->all())->orderBy('created_at')->limit(self::MESSAGE_LIMIT)
            ->get(['conversation_id', 'channel', 'direction', 'body', 'sent_at', 'created_at']);
        $byConversation = $conversations->pluck('code', 'id');

        return [
            'generado_el' => now()->toIso8601String(),
            'agencia' => (string) $this->context->tenant()->getAttribute('commercial_name'),
            'cliente' => collect(self::CLIENT_FIELDS)->mapWithKeys(fn (string $label, string $field): array => [$field => $client->{$field} ?? null])->all(),
            'contactos' => DB::table('crm_client_contacts')->where('client_id', $client->id)->orderBy('created_at')->get(['name', 'role', 'email', 'phone', 'is_primary'])->map(fn (object $row): array => (array) $row)->all(),
            'cotizaciones' => $quotes->map(fn (object $row): array => collect((array) $row)->except('id')->all())->all(),
            'reservas' => $reservations->map(fn (object $row): array => collect((array) $row)->except('id')->all())->all(),
            'pagos' => $payments->map(fn (object $row): array => (array) $row)->all(),
            'conversaciones' => $conversations->map(fn (object $row): array => [...collect((array) $row)->except('id')->all(), 'subject' => MessageCipher::open($row->subject)])->all(),
            'mensajes' => $messages->map(fn (mixed $row): array => [
                'conversacion' => $byConversation[$row->conversation_id] ?? null,
                'canal' => $row->channel,
                'direccion' => $row->direction,
                'texto' => MessageCipher::open($row->body),
                'enviado_el' => $row->sent_at ?? $row->created_at,
            ])->all(),
            'solicitudes_arco' => DB::table('crm_cases')->where('client_id', $client->id)->where('type_code', 'arco')->orderBy('created_at')->get(['code', 'request', 'status', 'due_date', 'created_at'])->map(fn (object $row): array => (array) $row)->all(),
            'consentimientos' => DB::table('mkt_consents')->where('subject_type', 'client')->where('subject_id', $client->id)->orderBy('created_at')->get(['channel', 'status', 'granted_at', 'source', 'policy_version', 'revoked_at'])->map(fn (object $row): array => (array) $row)->all(),
        ];
    }

    public function documents(object $client): Collection
    {
        $reservations = DB::table('booking_reservations')->where('client_id', $client->id)->pluck('id')->all();
        $versions = DB::table('quote_versions as v')->join('quote_quotes as q', 'q.id', '=', 'v.quote_id')->where('q.client_id', $client->id)->pluck('v.id')->all();

        return DB::table('sys_documents')
            ->where(fn ($query) => $query->where(fn ($inner) => $inner->where('entity_type', 'booking_reservations')->whereIn('entity_id', $reservations))->orWhere(fn ($inner) => $inner->where('entity_type', 'quote_versions')->whereIn('entity_id', $versions)))
            ->orderBy('created_at')->get(['id', 'file_name', 'storage_disk', 'storage_path', 'doc_type', 'created_at']);
    }

    public function build(object $client, string $code, string $path): array
    {
        $data = $this->data($client);
        $documents = $this->documents($client);
        $temp = tempnam(sys_get_temp_dir(), 'arco-') ?: throw new RuntimeException('No se pudo crear el archivo temporal.');
        $zip = new ZipArchive;

        if ($zip->open($temp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo armar el paquete de datos.');
        }

        $zip->addFromString('datos.json', (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('resumen.pdf', $this->files->make('PDF', $this->summary($data, $code), ReportBranding::for($this->context->tenant())));
        $zip->addFromString('LEEME.txt', $this->readme($data, $code));
        $included = 0;

        foreach ($documents as $document) {
            $disk = Storage::disk((string) $document->storage_disk);

            if ($disk->exists((string) $document->storage_path)) {
                $zip->addFromString('documentos/'.Str::of((string) $document->file_name)->replaceMatches('/[^\pL\pN._ -]+/u', '-')->limit(120, ''), (string) $disk->get((string) $document->storage_path));
                $included++;
            }
        }

        $zip->close();
        $bytes = (string) file_get_contents($temp);
        @unlink($temp);
        Storage::disk('local')->put($path, $bytes);

        return [
            'size' => strlen($bytes),
            'checksum' => hash('sha256', $bytes),
            'counts' => ['reservas' => count($data['reservas']), 'cotizaciones' => count($data['cotizaciones']), 'pagos' => count($data['pagos']), 'mensajes' => count($data['mensajes']), 'documentos' => $included],
        ];
    }

    private function summary(array $data, string $code): array
    {
        $rows = collect(self::CLIENT_FIELDS)->map(fn (string $label, string $field): array => ['campo' => $label, 'valor' => $this->text($data['cliente'][$field] ?? null)])->values();

        foreach ($data['reservas'] as $reservation) {
            $rows->push(['campo' => 'Reserva '.$reservation['code'], 'valor' => trim(($reservation['title'] ?? '').' · '.($reservation['status'] ?? '').' · '.$this->text($reservation['travel_from'] ?? null))]);
        }

        foreach ($data['pagos'] as $payment) {
            $rows->push(['campo' => 'Pago '.$payment['code'], 'valor' => $payment['currency'].' '.$payment['amount'].' · '.$this->text($payment['paid_on'] ?? null).' · '.$payment['status']]);
        }

        return [
            'title' => 'Datos personales de '.($data['cliente']['name'] ?? 'cliente'),
            'scope' => 'tenant',
            'filters' => ['from' => null, 'to' => null, 'label' => 'Paquete '.$code.' · derecho de acceso (Ley 29733)', 'sede' => null],
            'kpis' => [
                ['label' => 'Reservas', 'value' => count($data['reservas']), 'format' => 'number', 'hint' => null],
                ['label' => 'Cotizaciones', 'value' => count($data['cotizaciones']), 'format' => 'number', 'hint' => null],
                ['label' => 'Pagos', 'value' => count($data['pagos']), 'format' => 'number', 'hint' => null],
                ['label' => 'Mensajes', 'value' => count($data['mensajes']), 'format' => 'number', 'hint' => null],
            ],
            'table' => ['columns' => [['key' => 'campo', 'label' => 'Dato', 'format' => 'text'], ['key' => 'valor', 'label' => 'Valor', 'format' => 'text']], 'rows' => $rows->all(), 'totals' => null],
            'charts' => [],
        ];
    }

    private function readme(array $data, string $code): string
    {
        return implode("\n\n", [
            'Paquete de datos personales '.$code,
            'Preparado por '.$data['agencia'].' el '.Carbon::parse($data['generado_el'])->setTimezone($this->context->timezone())->format('d/m/Y H:i').' en respuesta a una solicitud de acceso (Ley 29733 de Protección de Datos Personales).',
            "Contenido:\n- datos.json: todos los datos que la agencia guarda de ti (ficha, contactos, cotizaciones, reservas, pagos, conversaciones, mensajes, solicitudes y consentimientos).\n- resumen.pdf: los mismos datos principales en un documento legible.\n- documentos/: cotizaciones, confirmaciones y otros documentos emitidos a tu nombre.",
            'Si algún dato no es correcto, puedes pedir su rectificación a la agencia.',
        ]);
    }

    private function text(mixed $value): string
    {
        return $value === null || $value === '' ? '—' : (string) $value;
    }
}
