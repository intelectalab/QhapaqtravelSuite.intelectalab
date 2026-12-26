<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\Support\Portfolio;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LeadInlineEdit
{
    public const FIELDS = ['owner_id', 'status', 'travel_date', 'pax'];

    public const STATUS = ['nuevo' => 'Nueva', 'contactado' => 'Contactada', 'calificado' => 'Calificada', 'convertido' => 'Convertida', 'descartado' => 'Descartada', 'duplicado' => 'Duplicada'];

    public function __construct(private readonly LeadWorkflow $workflow, private readonly TenantContext $context) {}

    public function apply(string $code, string $field, mixed $value, int $version, User $actor): array
    {
        $lead = DB::table('crm_leads')->where('code', $code)->whereNull('deleted_at')->first() ?? throw ApiException::notFound('La consulta no existe.');

        if (Portfolio::ownOnly($actor) && $lead->owner_id !== null && $lead->owner_id !== $actor->getKey()) {
            throw ApiException::forbidden('SCOPE_OWNERSHIP', 'Esta consulta pertenece a otro asesor.');
        }

        if ((int) $lead->lock_version !== $version) {
            throw $this->changed($lead, $field);
        }

        if ((string) $lead->{$field} === (string) $value) {
            return ['moved_activities' => 0];
        }

        $pending = $field === 'owner_id'
            ? DB::table('crm_activities')->where('related_type', 'lead')->where('related_id', $lead->id)->whereIn('status', ['pendiente', 'vencida'])->count()
            : 0;

        try {
            match ($field) {
                'owner_id' => $this->workflow->assign($code, (string) $value, false, null, $actor),
                'status' => $this->workflow->changeStatus($code, (string) $value, $version, $actor),
                default => $this->workflow->updateField($code, $field, $value, $version, $actor),
            };
        } catch (ApiException $exception) {
            if ($exception->ruleCode === 'STALE_VERSION') {
                throw $this->changed(DB::table('crm_leads')->where('id', $lead->id)->first(), $field);
            }

            throw $exception;
        }

        return ['moved_activities' => $pending];
    }

    private function changed(object $lead, string $field): ApiException
    {
        $by = $lead->updated_by ? DB::table('iam_users')->where('id', $lead->updated_by)->value('name') : null;
        $label = $this->label($lead, $field);
        $now = match ($field) {
            'owner_id' => $label === null ? 'ahora no tiene responsable' : "ahora el responsable es {$label}",
            'status' => "ahora está en {$label}",
            'travel_date' => $label === null ? 'ahora no tiene fecha de viaje' : "ahora viaja el {$label}",
            default => $label === null ? 'ahora no tiene pasajeros' : "ahora son {$label}",
        };

        return ApiException::conflict('LEAD_FIELD_CHANGED', ($by ?? 'Alguien')." cambió esta consulta mientras la veías: {$now}.", [
            'field' => $field,
            'current' => ['value' => $field === 'pax' ? (int) $lead->pax : $lead->{$field}, 'label' => $label],
            'lock_version' => (int) $lead->lock_version,
            'changed_by' => $by,
        ]);
    }

    private function label(object $lead, string $field): ?string
    {
        return match ($field) {
            'owner_id' => $lead->owner_id ? DB::table('iam_users')->where('id', $lead->owner_id)->value('name') : null,
            'status' => self::STATUS[$lead->status] ?? (string) $lead->status,
            'travel_date' => $lead->travel_date ? Carbon::parse((string) $lead->travel_date, $this->context->timezone())->format('d/m/Y') : null,
            default => (int) $lead->pax > 0 ? ((int) $lead->pax === 1 ? '1 pasajero' : "{$lead->pax} pasajeros") : null,
        };
    }
}
