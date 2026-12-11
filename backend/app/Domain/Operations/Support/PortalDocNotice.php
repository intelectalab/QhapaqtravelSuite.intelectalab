<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Admin\Support\StaffNotices;
use App\Domain\Iam\Models\User;
use Illuminate\Support\Facades\DB;

final class PortalDocNotice
{
    public const EVENT = 'documentos.recibido';

    public function __construct(private readonly OperationsSettings $settings, private readonly StaffNotices $notices) {}

    public function received(object $item, string $fileName, User $actor): int
    {
        $mode = $this->settings->portalDocNotify();

        if ($mode === 'nadie') {
            return 0;
        }

        $owner = DB::table('booking_reservations')->where('id', $item->reservation_id)->value('owner_id');
        $label = TravelDocDirectory::LABELS[$item->doc_type] ?? (string) $item->doc_type;
        $subject = "{$item->reservation_code} · {$label} de {$item->full_name} recibido";
        $body = "El cliente subió «{$fileName}» desde su portal. Revísalo en Operaciones › Documentos de viaje para aprobarlo u observarlo.";

        if ($mode === 'asesor') {
            return $this->notices->toUser($owner === null ? null : (string) $owner, self::EVENT, $subject, $body, 'ops_travel_doc', (string) $item->id, (string) $item->reservation_id, (string) $actor->getKey());
        }

        return $this->notices->toRoles(['operations'], self::EVENT, $subject, $body, 'ops_travel_doc', (string) $item->id, (string) $item->reservation_id, $owner === null ? [] : [(string) $owner], (string) $actor->getKey());
    }
}
