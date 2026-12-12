<?php

declare(strict_types=1);

namespace App\Domain\Operations\Actions;

use App\Domain\Finance\Support\DerivedTokens;
use App\Domain\Mobile\Support\OperatorResource;
use App\Domain\Operations\Support\CheckinPasses;
use App\Domain\Operations\Support\OperationsSettings;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class OfflineCheckinScans
{
    public const TYPE = 'checkin_scan';

    public const DUPLICATE_RULE = 'MOB-BR-06';

    public function __construct(
        private readonly TenantContext $context,
        private readonly CheckinPasses $passes,
        private readonly OperationsSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public static function storable(array $payload): array
    {
        $token = trim((string) ($payload['token'] ?? ''));
        unset($payload['token']);

        return $token === '' ? $payload : [...$payload, 'token_hash' => DerivedTokens::hash($token)];
    }

    public function manifest(OperatorResource $resource): array
    {
        $this->passes->assertScannable();
        $zone = $this->context->timezone();
        $now = Carbon::now($zone);
        $today = $now->toDateString();
        $enabled = $this->settings->enabled('qr_offline');
        $base = [
            'date' => $today,
            'enabled' => $enabled,
            'requires_in_progress' => $this->settings->enabled('qr_requires_in_progress'),
            'generated_at' => $now->copy()->utc()->toIso8601String(),
            'valid_until' => $now->copy()->endOfDay()->utc()->toIso8601String(),
            'services' => [],
        ];

        if (! $enabled) {
            return $base;
        }

        $assignments = (clone $resource->assignments())
            ->where('s.service_date', $today)
            ->whereIn('s.service_kind', CheckinPasses::KINDS)
            ->whereNotIn('a.status', ['cancelada'])
            ->whereNull('r.deleted_at')
            ->whereNotIn('r.status', ['borrador', 'cancelada'])
            ->orderBy('s.service_time')
            ->get(['a.id as assignment_id', 'a.status', 's.id as service_id', 's.code', 's.name', 's.service_time', 's.reservation_id']);

        $template = $this->passes->activeTemplate();
        $services = [];

        foreach ($assignments as $row) {
            $this->passes->ensure((string) $row->reservation_id);
            $signatures = $this->passes->signatures((string) $row->reservation_id, $template);
            $passengers = DB::table('booking_passengers')->where('reservation_id', $row->reservation_id)->where('is_placeholder', false)
                ->get(['id', 'full_name', 'birth_date', 'age', 'pax_type'])->keyBy('id');
            $passes = DB::table('ops_checkin_passes')->where('service_id', $row->service_id)->get(['passenger_id', 'token_hash', 'status', 'scanned_at']);

            $services[] = [
                'assignment_id' => $row->assignment_id,
                'service_id' => $row->service_id,
                'service_code' => $row->code,
                'name' => $row->name,
                'time' => $row->service_time ? mb_substr((string) $row->service_time, 0, 5) : null,
                'passes' => $passes->filter(fn (object $pass): bool => $passengers->has($pass->passenger_id))->map(fn (object $pass): array => [
                    'hash' => $pass->token_hash,
                    'passenger_id' => $pass->passenger_id,
                    'name' => $passengers[$pass->passenger_id]->full_name,
                    'status' => $pass->status,
                    'scanned_at' => $pass->scanned_at ? Carbon::parse((string) $pass->scanned_at)->utc()->toIso8601String() : null,
                    'waiver' => CheckinPasses::waiverState($passengers[$pass->passenger_id], $template, $signatures, $today),
                ])->values()->all(),
            ];
        }

        return [...$base, 'services' => $services];
    }

    public function apply(OperatorResource $resource, object $assignment, array $action, CarbonImmutable $at): array
    {
        if (! $resource->user->can('operations.checkin')) {
            throw ApiException::forbidden(null, 'Tu usuario no puede registrar ingresos con QR.', ['operations.checkin']);
        }

        $this->passes->assertScannable();
        $token = trim((string) (($action['payload'] ?? [])['token'] ?? ''));

        if ($token === '' || mb_strlen($token) > 120) {
            throw ApiException::unprocessable('MOB-BR-10', 'El escaneo no trae el código del pase.');
        }

        $pass = DB::table('ops_checkin_passes')->where('token_hash', DerivedTokens::hash($token))->lockForUpdate()->first();

        if ($pass === null) {
            throw ApiException::unprocessable('PASS_UNKNOWN', 'El código QR no corresponde a un pase de esta agencia.');
        }

        $service = DB::table('booking_reservation_services')->where('id', $pass->service_id)->first(['id', 'code', 'name', 'service_date']);
        $passenger = DB::table('booking_passengers')->where('id', $pass->passenger_id)->first(['id', 'full_name', 'birth_date', 'age', 'pax_type']);

        if ((string) $pass->service_id !== (string) $assignment->reservation_service_id) {
            throw ApiException::unprocessable('PASS_OTHER_SERVICE', 'El pase de '.$passenger->full_name.' es para «'.$service->name.'» del '.Carbon::parse((string) $service->service_date)->format('d/m/Y').'. No pertenece a este servicio.');
        }

        if ($pass->status === 'anulado') {
            throw ApiException::conflict('PASS_VOID', 'El pase de '.$passenger->full_name.' fue anulado antes de sincronizar el escaneo.');
        }

        $day = $at->setTimezone($this->context->timezone())->toDateString();

        if ((string) $service->service_date !== $day) {
            throw ApiException::unprocessable('SERVICE_NOT_TODAY', 'El escaneo de '.$passenger->full_name.' es del '.Carbon::parse($day)->format('d/m/Y').' y el servicio es del '.Carbon::parse((string) $service->service_date)->format('d/m/Y').'.');
        }

        if ($this->settings->enabled('qr_requires_in_progress') && ! in_array($assignment->status, ['en_curso', 'completada'], true)) {
            throw ApiException::conflict('OPS-BR-50', 'El escaneo se registró antes de iniciar el servicio. Inicia el servicio y vuelve a escanear.');
        }

        $template = $this->passes->activeTemplate();

        if ($this->passes->waiverRequired($template) && CheckinPasses::waiverState($passenger, $template, $this->passes->signatures((string) $pass->reservation_id, $template), $day) !== 'firmado') {
            throw ApiException::unprocessable('WAIVER_REQUIRED', $passenger->full_name.' aún no firma el deslinde de responsabilidad; el ingreso sin conexión no se registró.');
        }

        $device = mb_substr((string) $action['device_id'], 0, 80);
        $actor = $resource->user->getKey();
        $data = ['passenger_id' => (string) $passenger->id, 'passenger' => $passenger->full_name, 'scanned_at' => $at->utc()->toIso8601String()];

        if ($pass->status === 'usado') {
            $earlier = $pass->scanned_at === null || CarbonImmutable::parse((string) $pass->scanned_at)->greaterThan($at);

            if ($earlier) {
                DB::table('ops_checkin_passes')->where('id', $pass->id)->update(['scanned_at' => $at, 'scanned_by' => $actor, 'scan_device_id' => $device, 'updated_at' => now()]);
            }

            $this->markCheckin($assignment, (string) $passenger->id, $at, $action, (string) $actor);
            $this->audit->log('Check-in', (string) $service->code, 'checkin_duplicado', after: $passenger->full_name.' · offline '.$at->toIso8601String().($earlier ? ' · se conserva esta hora' : ' · se conserva la hora anterior'), actor: $resource->user);

            return ['result' => 'conflict_resolved', 'conflict_rule' => self::DUPLICATE_RULE, 'message' => $passenger->full_name.' ya tenía su ingreso registrado; se conserva la hora más temprana.', 'data' => $data];
        }

        DB::table('ops_checkin_passes')->where('id', $pass->id)->update(['status' => 'usado', 'scanned_at' => $at, 'scanned_by' => $actor, 'scan_device_id' => $device, 'updated_at' => now()]);
        $this->markCheckin($assignment, (string) $passenger->id, $at, $action, (string) $actor);
        DB::table('ops_assignments')->where('reservation_service_id', $service->id)->where(fn ($query) => $query->whereNull('first_checkin_at')->orWhere('first_checkin_at', '>', $at))->update(['first_checkin_at' => $at]);
        $this->audit->log('Check-in', (string) $service->code, 'checkin', after: $passenger->full_name.' · '.$device.((bool) ($action['offline'] ?? false) ? ' · offline '.$at->toIso8601String() : ''), actor: $resource->user);

        return ['result' => 'applied', 'data' => $data];
    }

    private function markCheckin(object $assignment, string $passengerId, CarbonImmutable $at, array $action, string $actor): void
    {
        if (! in_array($assignment->status, ['en_curso', 'completada'], true)) {
            return;
        }

        $current = DB::table('ops_assignment_checkins')->where('assignment_id', $assignment->id)->where('passenger_id', $passengerId)->whereNull('undone_at')->lockForUpdate()->first(['id', 'checked_at']);

        if ($current !== null) {
            if (CarbonImmutable::parse((string) $current->checked_at)->greaterThan($at)) {
                DB::table('ops_assignment_checkins')->where('id', $current->id)->update(['checked_at' => $at, 'updated_at' => now()]);
            }

            return;
        }

        DB::table('ops_assignment_checkins')->insert(['assignment_id' => $assignment->id, 'passenger_id' => $passengerId, 'checked_at' => $at, 'source' => 'app', 'client_action_id' => $action['client_action_id'], 'device_id' => $action['device_id'], 'created_by' => $actor, 'updated_by' => $actor]);
    }
}
