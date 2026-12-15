<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Support;

final class QuoteFollowUpKinds
{
    public const UNSEEN = 'no_vista';

    public const SEEN = 'vista';

    public const PURPOSE_LABEL = 'Servicio';

    public const KINDS = [
        self::UNSEEN => [
            'label' => 'Enviada y no vista',
            'purpose' => 'servicio',
            'activity_type' => 'llamada',
            'activity_subject' => 'Confirma que le llegó la cotización :code',
            'activity_detail' => 'El cliente aún no abre la propuesta. Puede que no le llegara, que cayera en correo no deseado o que el dato de contacto esté mal: confírmalo y reenvíala por otro canal.',
            'setting' => 'unseen_message',
            'channel_setting' => 'unseen_channel',
            'subject' => '¿Te llegó la propuesta «:title»?',
            'template' => 'cotizacion_seguimiento_no_vista',
        ],
        self::SEEN => [
            'label' => 'Vista y sin respuesta',
            'purpose' => 'servicio',
            'activity_type' => 'whatsapp',
            'activity_subject' => 'Pregunta qué le falta para decidir la cotización :code',
            'activity_detail' => 'El cliente abrió la propuesta y no respondió. Pregúntale qué le falta para decidir: precio, fechas, hoteles, forma de pago o consultarlo con alguien.',
            'setting' => 'seen_message',
            'channel_setting' => 'seen_channel',
            'subject' => 'Sobre tu propuesta «:title»',
            'template' => 'cotizacion_seguimiento_vista',
        ],
    ];

    public const STOP_REASONS = [
        'respuesta' => 'El cliente respondió',
        'actividad' => 'El asesor registró una actividad con el cliente',
        'aprobada' => 'La cotización se aprobó',
        'rechazada' => 'La cotización se rechazó',
        'vencida' => 'La cotización venció',
        'nueva_version' => 'Se abrió una nueva versión',
        'eliminada' => 'La cotización se eliminó',
        'asesor' => 'El asesor cortó la cadencia',
    ];

    public const STATUSES = ['activa' => 'Activa', 'pausada' => 'Pausada', 'detenida' => 'Detenida', 'completada' => 'Completada'];

    public const CLIENT_STATUSES = ['enviado' => 'Recordatorio enviado', 'omitido' => 'Recordatorio no enviado', 'fallido' => 'Recordatorio fallido', 'apagado' => 'Sin recordatorio al cliente'];

    public static function of(bool $viewed): string
    {
        return $viewed ? self::SEEN : self::UNSEEN;
    }

    public static function purpose(string $kind): string
    {
        return self::KINDS[$kind]['purpose'];
    }
}
