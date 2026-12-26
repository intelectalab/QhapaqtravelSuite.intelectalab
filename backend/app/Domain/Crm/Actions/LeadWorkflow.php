<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\Support\Advisors;
use App\Domain\Crm\Support\CatalogInterest;
use App\Domain\Crm\Support\ClientDocument;
use App\Domain\Crm\Support\CodeSequence;
use App\Domain\Crm\Support\CommercialWebhooks;
use App\Domain\Crm\Support\CrmCatalog;
use App\Domain\Crm\Support\CrmNotices;
use App\Domain\Crm\Support\LeadDuplicates;
use App\Domain\Crm\Support\LeadIntent;
use App\Domain\Crm\Support\PersonName;
use App\Domain\Crm\Support\Portfolio;
use App\Domain\Iam\Models\User;
use App\Domain\Marketing\Support\Attribution;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LeadWorkflow
{
    private const OPEN = ['nuevo', 'contactado', 'calificado'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CrmCatalog $catalog,
        private readonly TenantContext $context,
        private readonly ActivityWorkflow $activities,
        private readonly CodeSequence $codes,
        private readonly Advisors $advisors,
        private readonly CatalogInterest $interest,
        private readonly LeadDuplicates $matcher,
    ) {}

    public function create(array $data, User $actor): array
    {
        $data = [...$data, ...CrmCatalog::classify($data)];
        $this->assertCatalog($data);
        $matches = $this->duplicates($data['email'] ?? null, $data['phone'] ?? null);
        $resolution = $matches === [] ? null : ($data['duplicate_resolution'] ?? null);

        if ($matches !== [] && $resolution === null) {
            throw ApiException::conflict('CRM-BR-04', 'Ya existe una consulta o cliente con ese correo o teléfono. Elige qué hacer.', ['matches' => $matches]);
        }

        if ($resolution === 'merge') {
            return $this->absorbIncoming($data, $matches, $actor);
        }

        $owner = $this->initialOwner($data['owner_id'] ?? null, $actor);
        $destination = $this->interest->destination($data);
        $product = $this->interest->product($data);
        $first = $matches[0] ?? null;
        $code = $this->nextCode('crm_leads', 'LEAD-');
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($resolution === 'create_new' && $first) {
            $notes = trim("{$notes}\nRegistrado pese a coincidencia con {$first['code']}.");
        }

        $id = (string) Str::uuid7();
        DB::table('crm_leads')->insert([
            'id' => $id,
            'tenant_id' => $this->context->idOrFail(),
            'code' => $code,
            ...PersonName::values($data),
            'company' => $data['company'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'phone_norm' => $this->phoneNorm($data['phone'] ?? null),
            'channel_code' => $data['channel'],
            'source_code' => $data['source'],
            'interest_code' => $data['interest'],
            ...$destination,
            'product_id' => $product,
            'travel_date' => $data['travel_date'] ?? null,
            'pax' => (int) ($data['pax'] ?? 0),
            'status' => $resolution === 'mark_duplicate' ? 'duplicado' : 'nuevo',
            'owner_id' => $resolution === 'mark_duplicate' ? null : $owner,
            'score' => LeadIntent::quality($data),
            'notes' => $notes ?: null,
            'duplicate_of_type' => $resolution === 'mark_duplicate' ? $first['type'] : null,
            'duplicate_of_id' => $resolution === 'mark_duplicate' ? $first['id'] : null,
            'attribution' => Attribution::encode(Attribution::fromInput($data)),
            'assigned_at' => $owner ? now() : null,
            'created_by' => $actor->getKey(),
        ]);

        $this->audit->log('Lead', $code, 'crear', after: $resolution === 'mark_duplicate' ? 'duplicado' : 'nuevo');

        if ($resolution !== 'mark_duplicate') {
            app(CommercialWebhooks::class)->lead('lead.created', $id);

            if ($owner) {
                app(CommercialWebhooks::class)->lead('lead.assigned', $id);
            }
        }

        return ['code' => $code];
    }

    public function update(string $code, array $data, int $version, User $actor): void
    {
        $lead = $this->lead($code, $actor);
        $this->assertOpen($lead);
        $data = [...$data, ...CrmCatalog::classify($data)];
        $this->assertCatalog($data);

        $values = [
            ...PersonName::values($data),
            'company' => trim((string) ($data['company'] ?? '')) ?: null,
            'email' => trim((string) ($data['email'] ?? '')) ?: null,
            'phone' => trim((string) ($data['phone'] ?? '')) ?: null,
            'phone_norm' => $this->phoneNorm($data['phone'] ?? null),
            'channel_code' => $data['channel'],
            'source_code' => $data['source'],
            'interest_code' => $data['interest'],
            ...$this->interest->destination($data),
            'product_id' => $this->interest->product($data, $lead->product_id),
            'travel_date' => $data['travel_date'] ?? null,
            'pax' => (int) ($data['pax'] ?? 0),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];
        if ($values['travel_date'] && $values['travel_date'] !== $lead->travel_date && $values['travel_date'] < now($this->context->tenant()->timezone ?: 'America/Lima')->toDateString()) {
            throw ApiException::unprocessable('CRM-BR-05', 'La fecha de viaje no puede ser anterior a hoy.');
        }

        $labels = ['full_name' => 'Nombre', 'company' => 'Empresa', 'email' => 'Correo', 'phone' => 'Teléfono', 'channel_code' => 'Canal', 'source_code' => 'Fuente', 'interest_code' => 'Interés', 'destination_label' => 'Destino', 'product_id' => 'Producto de interés', 'travel_date' => 'Fecha de viaje', 'pax' => 'Pasajeros', 'notes' => 'Notas'];
        $changed = array_filter($labels, fn (string $label, string $field) => (string) $values[$field] !== (string) $lead->{$field}, ARRAY_FILTER_USE_BOTH);
        $owner = $data['owner_id'] ?? null;
        $reassign = $owner && $owner !== $lead->owner_id && ! Portfolio::ownOnly($actor);

        if ($changed === [] && ! $reassign) {
            return;
        }

        DB::transaction(function () use ($lead, $version, $values, $changed, $reassign, $owner, $actor): void {
            if ($changed !== []) {
                $this->save($lead, $version, $values, $actor);
                $this->audit->log('Lead', $lead->code, 'editar', after: implode(', ', $changed));
            } else {
                $this->save($lead, $version, [], $actor);
            }

            if ($reassign) {
                $this->assign($lead->code, (string) $owner, false, null, $actor);
            }
        });
    }

    public function updateField(string $code, string $field, mixed $value, int $version, User $actor): void
    {
        $lead = $this->lead($code, $actor);
        $this->assertOpen($lead);
        $label = ['travel_date' => 'Fecha de viaje', 'pax' => 'Pasajeros'][$field] ?? throw ApiException::unprocessable('VALIDATION_ERROR', 'Ese dato se edita desde el panel de la consulta.');

        if ((string) $lead->{$field} === (string) $value) {
            return;
        }

        if ($field === 'travel_date' && $value !== null && $value < now($this->context->tenant()->timezone ?: 'America/Lima')->toDateString()) {
            throw ApiException::unprocessable('CRM-BR-05', 'La fecha de viaje no puede ser anterior a hoy.');
        }

        $this->save($lead, $version, [$field => $value], $actor);
        $this->audit->log('Lead', $lead->code, 'editar', $label.': '.(blank($lead->{$field}) ? 'sin dato' : $lead->{$field}), $label.': '.(blank($value) ? 'sin dato' : $value));
    }

    private function initialOwner(?string $requested, User $actor): ?string
    {
        if (Portfolio::ownOnly($actor)) {
            return $actor->getKey();
        }

        if (! $requested) {
            return null;
        }

        if (! $actor->can('crm.records.reassign')) {
            throw ApiException::forbidden('CRM-BR-09', 'Solo Gerencia o la Administración pueden asignar consultas.', ['crm.records.reassign']);
        }

        if (! $this->advisors->has($requested)) {
            throw ApiException::unprocessable('CRM-BR-09', 'Elige un asesor activo de la lista.');
        }

        return $requested;
    }

    public function assign(string $code, string $ownerId, bool $firstContact, ?string $reason, User $actor): void
    {
        if (! $actor->can('crm.records.reassign')) {
            throw ApiException::forbidden('CRM-BR-09', 'Solo Gerencia o la Administración pueden asignar o reasignar consultas.', ['crm.records.reassign']);
        }

        $lead = $this->lead($code, $actor);
        $this->assertOpen($lead);

        if ($lead->owner_id === $ownerId) {
            throw ApiException::unprocessable('CRM-BR-09', 'Elige un asesor distinto del actual.');
        }

        if (! $this->advisors->has($ownerId)) {
            throw ApiException::unprocessable('CRM-BR-09', 'Elige un asesor activo de la lista.');
        }

        DB::transaction(function () use ($lead, $ownerId, $firstContact, $reason, $actor): void {
            DB::table('crm_leads')->where('id', $lead->id)->update([
                'owner_id' => $ownerId,
                'assigned_at' => now(),
                'lock_version' => $lead->lock_version + 1,
                'updated_by' => $actor->getKey(),
                'updated_at' => now(),
            ]);
            DB::table('crm_activities')->where('related_type', 'lead')->where('related_id', $lead->id)->whereIn('status', ['pendiente', 'vencida'])
                ->update(['owner_id' => $ownerId, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

            $before = $lead->owner_id ? DB::table('iam_users')->where('id', $lead->owner_id)->value('name') : null;
            $after = DB::table('iam_users')->where('id', $ownerId)->value('name');
            $this->audit->log('Lead', $lead->code, $lead->owner_id ? 'reasignar' : 'asignar', $before, trim($after.($reason ? " · {$reason}" : '')));
            app(CrmNotices::class)->leadAssigned((string) $lead->code, $ownerId, (string) $actor->getKey());
            app(CommercialWebhooks::class)->lead('lead.assigned', (string) $lead->id, ['previous_owner' => $before]);

            if ($firstContact) {
                $activity = $this->activities->scheduleFirstContact(DB::table('crm_leads')->where('id', $lead->id)->first(), $actor);
                DB::table('crm_activities')->where('code', $activity)->update(['owner_id' => $ownerId]);
            }
        });
    }

    public function take(string $code, User $actor): void
    {
        $taken = DB::table('crm_leads')->where('code', $code)->whereNull('owner_id')->whereNull('deleted_at')->whereIn('status', self::OPEN)
            ->update(['owner_id' => $actor->getKey(), 'taken_by' => $actor->getKey(), 'assigned_at' => now(), 'lock_version' => DB::raw('lock_version + 1'), 'updated_by' => $actor->getKey()]);

        if ($taken === 0) {
            throw ApiException::conflict('LEAD_TAKEN', 'Otro asesor tomó esta consulta antes que tú.');
        }

        $this->audit->log('Lead', $code, 'tomar_lead', after: $actor->name);
        app(CrmNotices::class)->leadTaken($code, (string) $actor->getKey(), (string) $actor->name);
        app(CommercialWebhooks::class)->lead('lead.assigned', (string) DB::table('crm_leads')->where('code', $code)->whereNull('deleted_at')->value('id'));
        $this->activities->scheduleFirstContact(DB::table('crm_leads')->where('code', $code)->first(), $actor);
    }

    public function changeStatus(string $code, string $status, int $version, User $actor, ?string $note = null): void
    {
        $lead = $this->lead($code, $actor);
        $this->assertOpen($lead);

        if ($status !== 'nuevo' && $lead->owner_id === null) {
            throw ApiException::conflict('CRM-BR-11', 'Asigna un responsable antes de avanzar la consulta.');
        }

        if ($status === 'calificado' && CrmCatalog::missing($lead) !== []) {
            throw self::unclassified(CrmCatalog::missing($lead));
        }

        if ($status === 'calificado' && $lead->score < 50) {
            throw ApiException::conflict('CRM-BR-10', 'Para marcarla como calificada el puntaje debe ser 50 o más. Califícala primero.');
        }

        $this->save($lead, $version, [
            'status' => $status,
            'first_contact_at' => $status !== 'nuevo' ? ($lead->first_contact_at ?? now()) : $lead->first_contact_at,
        ], $actor);
        $this->audit->log('Lead', $code, 'cambio_estado', $lead->status, trim($status.($note ? " · {$note}" : '')));

        if ($status === 'calificado' && $lead->status !== 'calificado') {
            app(CommercialWebhooks::class)->lead('lead.qualified', (string) $lead->id);
        }
    }

    public function qualify(string $code, array $bant, int $version, bool $markQualified, User $actor): array
    {
        $lead = $this->lead($code, $actor);
        $this->assertOpen($lead);
        $classification = $this->completedClassification($lead, $bant);
        $score = (int) $bant['budget'] + (int) $bant['authority'] + (int) $bant['need'] + (int) $bant['timeline'];

        if ($markQualified && $score < 50) {
            throw ApiException::conflict('CRM-BR-10', "El puntaje de calificación es {$score}; para calificar la consulta debe ser 50 o más.");
        }

        DB::transaction(function () use ($lead, $bant, $score, $version, $markQualified, $classification, $actor): void {
            DB::table('crm_lead_qualifications')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $lead->tenant_id,
                'lead_id' => $lead->id,
                'budget' => $bant['budget'],
                'authority' => $bant['authority'],
                'need' => $bant['need'],
                'timeline' => $bant['timeline'],
                'declared_amount' => $bant['amount'] ?? null,
                'currency' => isset($bant['amount']) ? ($bant['currency'] ?? 'PEN') : null,
                'notes' => $bant['notes'] ?? null,
                'qualified_by' => $actor->getKey(),
            ]);

            $this->save($lead, $version, [
                ...$classification,
                'score' => $score,
                'status' => $markQualified ? 'calificado' : $lead->status,
                'owner_id' => $lead->owner_id ?? $actor->getKey(),
                'first_contact_at' => $lead->first_contact_at ?? now(),
            ], $actor);
        });

        if ($classification !== []) {
            $this->audit->log('Lead', $code, 'clasificar', after: collect($classification)->map(fn (string $value, string $column) => $this->catalog->label(collect(CrmCatalog::CLASSIFICATION)->firstWhere('column', $column)['kind'], $value))->implode(', '));
        }

        $this->audit->log('Lead', $code, 'calificar', (string) $lead->score, "BANT {$score}");

        if ($markQualified && $lead->status !== 'calificado') {
            app(CommercialWebhooks::class)->lead('lead.qualified', (string) $lead->id, ['bant' => ['budget' => (int) $bant['budget'], 'authority' => (int) $bant['authority'], 'need' => (int) $bant['need'], 'timeline' => (int) $bant['timeline']]]);
        }

        return ['score' => $score, 'qualified' => $markQualified];
    }

    public function discard(string $code, string $reason, ?string $detail, int $version, User $actor): void
    {
        $lead = $this->lead($code, $actor);
        $this->assertOpen($lead);

        if (! $this->catalog->has('discard_reason', $reason)) {
            throw ApiException::unprocessable('CRM-BR-14', 'Elige un motivo de la lista.');
        }

        $steps = ['nuevo' => 2, 'contactado' => 4, 'calificado' => 6];
        DB::transaction(function () use ($lead, $version, $reason, $detail, $steps, $actor): void {
            $this->save($lead, $version, [
                'status' => 'descartado',
                'discard_reason_code' => $reason,
                'discard_detail' => $detail,
                'discarded_at' => now(),
                'discarded_at_step' => $steps[$lead->status] ?? 0,
            ], $actor);
            DB::table('crm_activities')->where('related_type', 'lead')->where('related_id', $lead->id)->whereIn('status', ['pendiente', 'vencida'])->update([
                'status' => 'completada',
                'result' => 'Cerrada automáticamente: consulta descartada',
                'auto_closed' => true,
                'completed_at' => now(),
                'updated_by' => $actor->getKey(),
                'updated_at' => now(),
            ]);
        });
        $this->audit->log('Lead', $code, 'descartar', $lead->status, $this->catalog->label('discard_reason', $reason));
        app(CommercialWebhooks::class)->lead('lead.discarded', (string) $lead->id);
    }

    public function reopen(string $code, int $version, User $actor): void
    {
        $lead = $this->lead($code, $actor);

        if (! in_array($lead->status, ['descartado', 'duplicado'], true)) {
            throw ApiException::conflict('LEAD_NOT_CLOSED', 'Solo se reabren consultas descartadas o marcadas como duplicadas.');
        }

        $this->save($lead, $version, ['status' => 'nuevo', 'duplicate_of_type' => null, 'duplicate_of_id' => null], $actor);
        $this->audit->log('Lead', $code, 'reabrir', $lead->status, 'nuevo');
    }

    public function markDuplicate(string $code, string $type, string $id, int $version, User $actor): void
    {
        $lead = $this->lead($code, $actor);
        $this->assertOpen($lead);
        $match = collect($this->duplicates($lead->email, $lead->phone, $lead->id))->first(fn (array $item) => $item['type'] === $type && $item['id'] === $id);

        if ($match === null) {
            throw ApiException::unprocessable('CRM-BR-04', 'Elige una de las coincidencias por correo o teléfono.');
        }

        $this->save($lead, $version, ['status' => 'duplicado', 'duplicate_of_type' => $type, 'duplicate_of_id' => $id], $actor);
        $this->audit->log('Lead', $code, 'marcar_duplicado', $lead->status, "duplicado de {$match['code']}");
    }

    public function merge(string $code, string $sourceId, User $actor): array
    {
        $target = $this->lead($code, $actor);
        $this->assertOpen($target);
        $found = DB::table('crm_leads')->where('id', $sourceId)->whereNull('deleted_at')->value('code') ?? throw ApiException::notFound('La consulta que quieres fusionar no existe.');
        $source = $this->lead((string) $found, $actor);

        if ($source->id === $target->id) {
            throw ApiException::unprocessable('CRM-BR-04', 'Elige otra consulta para fusionar.');
        }

        if (in_array($source->status, ['convertido', 'duplicado'], true)) {
            throw ApiException::conflict('CRM-BR-04', 'Esa consulta ya está convertida o marcada como duplicada y no se puede fusionar.');
        }

        $coincides = collect($this->duplicates($target->email, $target->phone, $target->id))->contains(fn (array $item) => $item['type'] === 'lead' && $item['id'] === $source->id);

        if (! $coincides) {
            throw ApiException::unprocessable('CRM-BR-04', 'Solo se fusionan consultas que coinciden por correo o teléfono.');
        }

        return DB::transaction(function () use ($target, $source, $actor): array {
            $target = DB::table('crm_leads')->where('id', $target->id)->lockForUpdate()->first();
            $source = DB::table('crm_leads')->where('id', $source->id)->lockForUpdate()->first();
            $values = $this->filledFrom($target, (array) $source);
            $values['score'] = max((int) $target->score, (int) $source->score);

            DB::table('crm_leads')->where('id', $target->id)->update([...$values, 'lock_version' => $target->lock_version + 1, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            DB::table('crm_leads')->where('id', $source->id)->update([
                'status' => 'duplicado',
                'duplicate_of_type' => 'lead',
                'duplicate_of_id' => $target->id,
                'lock_version' => $source->lock_version + 1,
                'updated_by' => $actor->getKey(),
                'updated_at' => now(),
            ]);
            $moved = DB::table('crm_activities')->where('related_type', 'lead')->where('related_id', $source->id)
                ->update(['related_id' => $target->id, 'merged_from_lead_id' => $source->id, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

            $this->audit->log('Lead', $source->code, 'fusionar', $source->status, "duplicado de {$target->code}");
            $this->audit->log('Lead', $target->code, 'fusionar', null, "absorbe {$source->code}".($moved > 0 ? " · {$moved} ".($moved === 1 ? 'actividad' : 'actividades') : ''));

            return ['code' => $target->code, 'merged' => $source->code, 'activities' => $moved];
        });
    }

    private function completedClassification(object $lead, array $input): array
    {
        $values = [];

        foreach (CrmCatalog::CLASSIFICATION as $key => $field) {
            $code = trim((string) ($input[$key] ?? ''));

            if ($code === '' || $code === CrmCatalog::UNCLASSIFIED || $code === $lead->{$field['column']}) {
                continue;
            }

            if (! $this->catalog->has($field['kind'], $code)) {
                throw ApiException::unprocessable('CRM-BR-01', 'Elige la fuente, el canal y el interés de la lista.');
            }

            $values[$field['column']] = $code;
        }

        $missing = CrmCatalog::missing((object) [...(array) $lead, ...$values]);

        if ($missing !== []) {
            throw self::unclassified($missing);
        }

        return $values;
    }

    private static function unclassified(array $missing): ApiException
    {
        return ApiException::conflict('LEAD_UNCLASSIFIED', 'Para calificarla, completa '.CrmCatalog::missingText($missing).' de la consulta.', ['missing' => $missing])->withHelp('crm-leads', 'marcarla como calificada');
    }

    private function absorbIncoming(array $data, array $matches, User $actor): array
    {
        $candidates = collect($matches)->where('type', 'lead')->whereIn('status', self::OPEN);
        $chosen = ! empty($data['merge_into']) ? $candidates->firstWhere('code', $data['merge_into']) : $candidates->first();

        if ($chosen === null) {
            throw ApiException::unprocessable('CRM-BR-04', 'Solo se fusiona con una consulta abierta que coincida por correo o teléfono.');
        }

        $target = $this->lead($chosen['code'], $actor);
        $incoming = [
            'company' => $data['company'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            ...$this->interest->destination($data),
            'product_id' => $this->interest->product($data),
            'travel_date' => $data['travel_date'] ?? null,
            'pax' => (int) ($data['pax'] ?? 0),
            'channel_code' => $data['channel'],
            'source_code' => $data['source'],
            'interest_code' => $data['interest'],
        ];
        $values = $this->filledFrom($target, $incoming);
        unset($values['notes']);
        $stamp = Carbon::now($this->context->tenant()->timezone ?: 'America/Lima')->locale('es')->translatedFormat('d M');
        $source = $this->catalog->label('lead_source', $data['source']);
        $note = trim("[Fusionado {$stamp} · {$source}/".$this->catalog->label('lead_channel', $data['channel']).'] '.trim((string) ($data['notes'] ?? '')));
        $values['notes'] = trim(($target->notes ? $target->notes."\n" : '').$note);
        $values['score'] = min(100, (int) $target->score + 5);
        $attribution = Attribution::merge($target->attribution ?? null, Attribution::fromInput($data));

        if ($attribution !== null) {
            $values['attribution'] = Attribution::encode($attribution);
        }

        $this->save($target, (int) $target->lock_version, $values, $actor);
        $this->audit->log('Lead', $target->code, 'fusionar', "ingreso {$source}", "fusionado en {$target->code}");

        return ['code' => $target->code, 'merged' => true];
    }

    private function filledFrom(object $target, array $source): array
    {
        $values = [];
        foreach (['company', 'email', 'phone', 'destination_id', 'destination_label', 'product_id', 'travel_date', 'notes'] as $field) {
            if (blank($target->{$field}) && ! blank($source[$field] ?? null)) {
                $values[$field] = $source[$field];
            }
        }

        if (isset($values['phone'])) {
            $values['phone_norm'] = $this->phoneNorm((string) $values['phone']);
        }

        foreach (array_column(CrmCatalog::CLASSIFICATION, 'column') as $column) {
            $incoming = (string) ($source[$column] ?? '');

            if ($target->{$column} === CrmCatalog::UNCLASSIFIED && $incoming !== '' && $incoming !== CrmCatalog::UNCLASSIFIED) {
                $values[$column] = $incoming;
            }
        }

        if ((int) $target->pax === 0 && (int) ($source['pax'] ?? 0) > 0) {
            $values['pax'] = (int) $source['pax'];
        }

        return $values;
    }

    public function convert(string $code, array $data, int $version, User $actor): array
    {
        $lead = $this->lead($code, $actor);

        if ($lead->status !== 'calificado') {
            throw ApiException::conflict('CRM-BR-12', 'Solo se convierten consultas calificadas.');
        }

        return DB::transaction(function () use ($lead, $data, $version, $actor): array {
            $client = ! empty($data['client_code'])
                ? $this->existingClient((string) $data['client_code'], $actor)
                : $this->createClient($lead, $data, $actor);
            $this->leadContact($lead, $client, empty($data['client_code']), $actor);

            $stageCode = $data['stage'] ?? 'descubrimiento';
            $stage = DB::table('crm_pipeline_stages')->where('code', $stageCode)->first() ?? throw ApiException::unprocessable('STAGE', 'Elige una etapa del embudo.');
            $owner = $this->opportunityOwner($data['owner_id'] ?? null, $lead, $actor);
            $opportunityCode = $this->nextCode('crm_opportunities', 'OPP-');
            $opportunityId = (string) Str::uuid7();
            DB::table('crm_opportunities')->insert([
                'id' => $opportunityId,
                'tenant_id' => $lead->tenant_id,
                'code' => $opportunityCode,
                'client_id' => $client->id,
                'title' => trim($data['opportunity_title']),
                'stage' => $stageCode,
                'amount' => $data['amount'],
                'currency' => $data['currency'],
                'probability' => (int) ($stage->default_probability ?? 20),
                'expected_close_date' => $data['expected_close_date'],
                'owner_id' => $owner,
                'destination_label' => $lead->destination_label,
                'product_id' => $lead->product_id,
                'pax' => $lead->pax,
                'lead_id' => $lead->id,
                'origin' => 'lead',
                'attribution' => $lead->attribution ?? null,
                'created_by' => $actor->getKey(),
            ]);

            $this->save($lead, $version, [
                'status' => 'convertido',
                'converted_client_id' => $client->id,
                'converted_opportunity_id' => $opportunityId,
                'converted_at' => now(),
                'converted_by' => $actor->getKey(),
            ], $actor);

            $this->audit->log('Oportunidad', $opportunityCode, 'crear', after: "desde {$lead->code}");
            $this->audit->log('Lead', $lead->code, 'convertir', 'calificado', "{$client->code} + {$opportunityCode}");
            app(CrmNotices::class)->leadConverted((string) $lead->code, $owner ? (string) $owner : null, (string) $opportunityCode, (string) $actor->getKey());
            app(CommercialWebhooks::class)->lead('lead.converted', (string) $lead->id);
            $activity = ($data['schedule_discovery_meeting'] ?? false) ? $this->scheduleDiscovery($opportunityCode, trim($data['opportunity_title']), $owner, $actor) : null;

            return ['client' => $client->code, 'opportunity' => $opportunityCode, 'activity' => $activity];
        });
    }

    private function leadContact(object $lead, object $client, bool $created, User $actor): void
    {
        $contact = ['name' => $lead->full_name, 'email' => $lead->email, 'phone' => $lead->phone];

        if ($created) {
            if ($client->kind === 'empresa') {
                app(ClientContacts::class)->add($client, [...$contact, 'role' => 'Contacto principal', 'is_primary' => true], $actor);
            }

            return;
        }

        $email = Str::lower(trim((string) $lead->email));

        if ($email === '' || Str::lower(trim((string) $client->email)) === $email || DB::table('crm_client_contacts')->where('client_id', $client->id)->whereRaw('lower(email) = ?', [$email])->exists()) {
            return;
        }

        app(ClientContacts::class)->add($client, [...$contact, 'role' => "Contacto desde {$lead->code}", 'secondary' => true], $actor);
    }

    private static function suggestedSegment(object $lead): string
    {
        $interest = Str::lower((string) $lead->interest_code);

        return match (true) {
            str_contains($interest, 'corporativ') => 'Corporativo',
            str_contains($interest, 'promocion') || (int) $lead->pax >= 10 => 'Grupos',
            default => 'Retail',
        };
    }

    private function existingClient(string $code, User $actor): object
    {
        $client = DB::table('crm_clients')->where('code', $code)->whereNull('deleted_at')->first() ?? throw ApiException::unprocessable('CRM-BR-16', 'Elige un cliente de la lista.');

        if (Portfolio::ownOnly($actor) && $client->owner_id !== $actor->getKey()) {
            throw ApiException::forbidden('CRM-BR-21', 'Solo puedes vincular clientes de tu cartera.');
        }

        return $client;
    }

    private function opportunityOwner(?string $requested, object $lead, User $actor): string
    {
        if (Portfolio::ownOnly($actor) || ! $requested) {
            return $lead->owner_id ?? $actor->getKey();
        }

        if (! $this->advisors->has($requested)) {
            throw ApiException::unprocessable('CRM-BR-31', 'Elige un responsable activo de la lista.');
        }

        return $requested;
    }

    private function scheduleDiscovery(string $opportunityCode, string $title, string $owner, User $actor): string
    {
        $due = now($this->context->tenant()->timezone ?: 'America/Lima')->addWeekday()->setTime(10, 0);
        $code = $this->activities->create([
            'type' => 'reunion',
            'subject' => "Reunión de descubrimiento — {$title}",
            'related_type' => 'opportunity',
            'related_code' => $opportunityCode,
            'owner_id' => $owner,
            'due_at' => $due->toIso8601String(),
        ], $actor);

        return $code;
    }

    private function createClient(object $lead, array $data, User $actor): object
    {
        $type = $data['doc_type'];
        $kind = $data['kind'] ?? ($type === 'RUC' ? 'empresa' : 'persona');
        $country = trim((string) ($data['country'] ?? '')) ?: 'Perú';
        $number = ClientDocument::normalize($kind, $type, (string) $data['doc_number'], $country);
        $segment = $data['segment'] ?? self::suggestedSegment($lead);

        if (! empty($data['segment']) && ! $this->catalog->options()->get('client_segment', collect())->pluck('label')->contains($segment)) {
            throw ApiException::unprocessable('CRM-BR-01', 'Elige el segmento de la lista.');
        }

        $existing = DB::table('crm_clients')->where('doc_type', $type)->where('doc_number', $number)->whereNull('deleted_at')->first(['code', 'name']);

        if ($existing) {
            throw ApiException::conflict('CRM-BR-16', "Ya existe un cliente con ese documento: {$existing->name} ({$existing->code}). Vincúlalo en lugar de crear otro.");
        }

        $code = $this->nextCode('crm_clients', 'CLI-');
        $id = (string) Str::uuid7();
        DB::table('crm_clients')->insert([
            'id' => $id,
            'tenant_id' => $lead->tenant_id,
            'code' => $code,
            'kind' => $kind,
            ...$this->convertedName($kind, $data, $lead),
            'doc_type' => $type,
            'doc_number' => $number,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'phone_norm' => $lead->phone_norm,
            'country' => $country,
            'city' => $data['city'] ?? null,
            'segment_code' => $segment,
            'owner_id' => $lead->owner_id ?? $actor->getKey(),
            'tags' => '{"'.str_replace('"', '', $this->catalog->label('lead_source', $lead->source_code)).'"}',
            'source_lead_id' => $lead->id,
            'created_by' => $actor->getKey(),
        ]);
        $this->audit->log('Cliente', $code, 'crear', after: "desde {$lead->code}");

        return DB::table('crm_clients')->where('id', $id)->first();
    }

    private function lead(string $code, User $actor): object
    {
        $lead = DB::table('crm_leads')->where('code', $code)->whereNull('deleted_at')->first() ?? throw ApiException::notFound('La consulta no existe.');

        if (Portfolio::ownOnly($actor) && $lead->owner_id !== null && $lead->owner_id !== $actor->getKey()) {
            throw ApiException::forbidden('SCOPE_OWNERSHIP', 'Esta consulta pertenece a otro asesor.');
        }

        return $lead;
    }

    private function assertOpen(object $lead): void
    {
        if (! in_array($lead->status, self::OPEN, true)) {
            throw ApiException::conflict('LEAD_CLOSED', 'Esta consulta ya está cerrada y no admite cambios.');
        }
    }

    private function save(object $lead, int $version, array $values, User $actor): void
    {
        $updated = DB::table('crm_leads')->where('id', $lead->id)->where('lock_version', $version)
            ->update([...$values, 'lock_version' => $version + 1, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);

        if ($updated === 0) {
            throw ApiException::conflict('STALE_VERSION', 'Alguien cambió esta consulta mientras la veías. Recarga la página e inténtalo de nuevo.');
        }
    }

    private function assertCatalog(array $data): void
    {
        foreach (['source' => 'lead_source', 'channel' => 'lead_channel', 'interest' => 'lead_interest'] as $field => $kind) {
            if (! $this->catalog->has($kind, (string) ($data[$field] ?? ''))) {
                throw ApiException::unprocessable('CRM-BR-01', 'Elige la fuente, el canal y el interés de la lista.');
            }
        }
    }

    private function duplicates(?string $email, ?string $phone, ?string $excludeId = null): array
    {
        return $this->matcher->find($email, $phone, $excludeId);
    }

    private function convertedName(string $kind, array $data, object $lead): array
    {
        if ($kind === 'persona' && PersonName::given($data)) {
            return PersonName::values($data, 'name', 'name');
        }

        $name = trim((string) ($data['name'] ?? ''));

        if ($name !== '') {
            return ['name' => $name];
        }

        if ($kind === 'empresa') {
            return ['name' => $lead->company ?: $lead->full_name];
        }

        return $lead->given_names ? PersonName::values((array) $lead, 'full_name', 'name') : ['name' => $lead->full_name];
    }

    private function phoneNorm(?string $phone): ?string
    {
        return LeadDuplicates::phoneNorm($phone);
    }

    private function nextCode(string $table, string $prefix): string
    {
        return $this->codes->next($table, $prefix);
    }
}
