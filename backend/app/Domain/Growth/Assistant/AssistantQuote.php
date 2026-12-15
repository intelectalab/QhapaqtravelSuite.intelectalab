<?php

declare(strict_types=1);

namespace App\Domain\Growth\Assistant;

use App\Domain\Growth\Shared\GrowthRules;
use App\Domain\Iam\Models\User;
use App\Domain\Quotes\Actions\QuoteBuilder;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AssistantQuote
{
    public const KINDS = ['itinerary', 'quote_draft'];

    public const PERMISSION = 'quotes.create';

    public function __construct(
        private readonly AssistantWorkflow $workflow,
        private readonly AssistantDraft $drafts,
        private readonly QuoteBuilder $builder,
        private readonly GrowthRules $rules,
        private readonly AuditLogger $audit,
    ) {}

    public static function buildable(object $request): bool
    {
        return $request->status === 'completed' && in_array($request->kind, self::KINDS, true) && $request->source_type !== 'quote';
    }

    public function preview(string $id, array $data, User $actor): array
    {
        $request = $this->request($id, $actor, false);
        [$lines, $skipped] = $this->lines($request, $data, $actor);

        return [
            'lines' => $lines,
            'skipped' => $skipped,
            'pricing' => $lines === [] ? null : $this->builder->preview($this->payload($request, $data, $lines), $actor),
        ];
    }

    public function create(string $id, array $data, User $actor): array
    {
        return DB::transaction(function () use ($id, $data, $actor): array {
            $request = $this->request($id, $actor, true);
            [$lines, $skipped] = $this->lines($request, $data, $actor);

            if ($lines === []) {
                throw ApiException::unprocessable('AI-QTE-01', 'Ningún servicio del borrador tiene tarifa para esas fechas. Cambia la fecha de inicio o arma la cotización a mano.', ['skipped' => $skipped]);
            }

            $code = $this->builder->create($this->payload($request, $data, $lines, $skipped), $actor);
            $output = [...(array) json_decode((string) $request->output, true), 'quote_code' => $code];
            DB::table('sys_ai_requests')->where('id', $request->id)->update(['status' => 'applied', 'applied_at' => now(), 'output' => json_encode($output, JSON_UNESCAPED_UNICODE)]);
            $this->audit->log('Pedido IA', (string) $request->id, 'crear_cotizacion', 'completed', $code.' · '.count($lines).' servicios'.($skipped === [] ? '' : ' · '.count($skipped).' sin tarifa'));

            return ['quote' => $code, 'lines' => count($lines), 'skipped' => $skipped, 'request' => $this->workflow->show($id, $actor)];
        });
    }

    private function request(string $id, User $actor, bool $lock): object
    {
        $this->rules->ensure('R-AI-ASSISTANT', AssistantWorkflow::PERMISSION);
        $request = $this->workflow->find($id, $actor, $lock);

        if (! self::buildable($request)) {
            throw ApiException::conflict('SC-03', $request->status === 'applied' ? 'Este borrador ya se usó.' : 'Solo un itinerario o un borrador de cotización terminado se convierte en cotización.');
        }

        return $request;
    }

    private function lines(object $request, array $data, User $actor): array
    {
        $start = Carbon::parse((string) $data['travel_from']);
        $pax = (int) $data['pax'];
        $lines = [];
        $skipped = [];

        foreach ($this->candidates($request) as $candidate) {
            $row = ['product_code' => $candidate['product_code'], 'date' => $start->copy()->addDays($candidate['offset'])->toDateString(), 'qty' => 1, 'pax' => $pax, 'segment' => 'Adulto'];

            try {
                $this->builder->preview(['client_code' => $data['client_code'], 'currency' => $data['currency'], 'items' => [$row], 'pax_adt' => $pax], $actor);
                $lines[] = $row;
            } catch (ApiException $error) {
                $skipped[] = ['product_code' => $candidate['product_code'], 'name' => $candidate['name'], 'date' => $row['date'], 'reason' => $error->getMessage()];
            }
        }

        return [$lines, $skipped];
    }

    private function candidates(object $request): array
    {
        $output = (array) json_decode((string) $request->output, true);
        $draft = $this->drafts->present((string) $request->kind, $output);
        $products = $draft['products'] ?? [];

        if ($request->kind === 'itinerary') {
            $candidates = [];
            $previous = null;

            foreach ($draft['days'] as $index => $day) {
                $code = $day['product_code'];

                if ($code !== null && $code !== $previous && isset($products[$code])) {
                    $candidates[] = ['product_code' => (string) $code, 'name' => (string) $products[$code]['name'], 'offset' => max(0, ($day['day'] ?: $index + 1) - 1)];
                }

                $previous = $code;
            }

            return $candidates;
        }

        return collect($draft['items'])->filter(fn (array $item): bool => isset($products[$item['product_code']]))
            ->map(fn (array $item): array => ['product_code' => $item['product_code'], 'name' => (string) $products[$item['product_code']]['name'], 'offset' => 0])
            ->values()->all();
    }

    private function payload(object $request, array $data, array $lines, array $skipped = []): array
    {
        $output = (array) json_decode((string) $request->output, true);
        $draft = $this->drafts->present((string) $request->kind, $output);
        $days = $request->kind === 'itinerary' ? max(1, count($draft['days'])) : 1;
        $start = Carbon::parse((string) $data['travel_from']);
        $missing = $skipped === [] ? '' : "\n\nSin tarifa para esas fechas, no se agregaron:\n".collect($skipped)->map(fn (array $line): string => '· '.$line['name'].' ('.Carbon::parse($line['date'])->format('d/m/Y').')')->implode("\n");

        return [
            'client_code' => $data['client_code'],
            'opportunity_code' => $data['opportunity_code'] ?? null,
            'title' => trim((string) ($data['title'] ?? '')) ?: ($draft['title'] ?? 'Propuesta'),
            'travel_from' => $start->toDateString(),
            'travel_to' => $start->copy()->addDays(max($days, collect($lines)->map(fn (array $line): int => (int) $start->diffInDays(Carbon::parse($line['date'])) + 1)->max() ?? 1) - 1)->toDateString(),
            'currency' => $data['currency'],
            'pax_adt' => (int) $data['pax'],
            'items' => $lines,
            'notes' => mb_substr($this->drafts->text((string) $request->kind, $output).$missing, 0, 2000),
        ];
    }
}
