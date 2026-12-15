<?php

declare(strict_types=1);

namespace App\Domain\Quotes\Support;

use App\Domain\Admin\Support\TenantSettings;
use App\Domain\Iam\Models\User;
use App\Domain\Integrations\Mail\AgencyMailbox;
use App\Domain\Integrations\Support\AgencyIntegrations;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Concurrency\IfMatch;
use App\Domain\Shared\Errors\ApiException;
use App\Domain\Shared\Time\BusinessHours;
use Illuminate\Support\Facades\DB;

final class FollowUpSettings
{
    public const SECTION = 'quote_follow_up';

    public const UNSEEN_CHANNELS = ['otro' => 'Un canal distinto al del envío', 'email' => 'Correo', 'whatsapp' => 'WhatsApp'];

    public const SEEN_CHANNELS = ['mismo' => 'El mismo canal del envío', 'email' => 'Correo', 'whatsapp' => 'WhatsApp'];

    public const LIMITS = ['first_days' => [1, 14], 'repeat_days' => [1, 14], 'max_steps' => [1, 5]];

    public const VARIABLES = ['nombre', 'titulo', 'codigo', 'enlace', 'asesor', 'agencia'];

    public const MESSAGE_MAX = 1000;

    public const DEFAULTS = [
        'enabled' => true,
        'first_days' => 2,
        'repeat_days' => 3,
        'max_steps' => 2,
        'client_reminders' => false,
        'unseen_channel' => 'otro',
        'seen_channel' => 'mismo',
        'unseen_message' => 'Hola {{nombre}}, te enviamos la propuesta «{{titulo}}» y queremos asegurarnos de que te llegó. Puedes verla aquí: {{enlace}}. Si prefieres recibirla por otro medio, respóndenos este mensaje. {{asesor}}, {{agencia}}',
        'seen_message' => 'Hola {{nombre}}, vimos que revisaste la propuesta «{{titulo}}». ¿Te falta algo para decidir? Fechas, hoteles, precio o forma de pago: cuéntanos y lo ajustamos. La propuesta sigue aquí: {{enlace}}. {{asesor}}, {{agencia}}',
    ];

    private const LABELS = [
        'enabled' => 'Seguimiento automático',
        'first_days' => 'Primer paso (días después del envío)',
        'repeat_days' => 'Días entre pasos',
        'max_steps' => 'Pasos como máximo',
        'client_reminders' => 'Recordatorio al cliente',
        'unseen_channel' => 'Canal si no la vio',
        'seen_channel' => 'Canal si la vio',
        'unseen_message' => 'Mensaje si no la vio',
        'seen_message' => 'Mensaje si la vio',
    ];

    public function __construct(
        private readonly TenantSettings $settings,
        private readonly AuditLogger $audit,
        private readonly BusinessHours $hours,
        private readonly AgencyMailbox $mailbox,
        private readonly AgencyIntegrations $integrations,
    ) {}

    public function read(): array
    {
        return self::merge($this->settings->section(self::SECTION));
    }

    public function overview(User $viewer): array
    {
        $row = DB::table('sys_settings as s')->leftJoin('iam_users as u', 'u.id', '=', 's.updated_by')->where('s.section', self::SECTION)->first(['s.lock_version', 's.updated_at', 'u.name']);

        return [
            ...$this->read(),
            'defaults' => self::DEFAULTS,
            'options' => [
                'unseen_channel' => self::options(self::UNSEEN_CHANNELS),
                'seen_channel' => self::options(self::SEEN_CHANNELS),
                'limits' => self::LIMITS,
                'variables' => self::VARIABLES,
            ],
            'purpose' => QuoteFollowUpKinds::PURPOSE_LABEL,
            'mail_from_platform' => $this->mailbox->connection() === null,
            'whatsapp_ready' => $this->integrations->usable('whatsapp'),
            'business_hours' => ['summary' => $this->hours->summary(), 'configured' => $this->hours->configured()],
            'lock_version' => (int) ($row->lock_version ?? 0),
            'updated_at' => $row->updated_at ?? null,
            'updated_by' => $row->name ?? null,
            'can_manage' => $viewer->can('admin.settings.manage'),
        ];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['sometimes', 'boolean'],
            'first_days' => ['sometimes', 'integer', 'between:'.implode(',', self::LIMITS['first_days'])],
            'repeat_days' => ['sometimes', 'integer', 'between:'.implode(',', self::LIMITS['repeat_days'])],
            'max_steps' => ['sometimes', 'integer', 'between:'.implode(',', self::LIMITS['max_steps'])],
            'client_reminders' => ['sometimes', 'boolean'],
            'unseen_channel' => ['sometimes', 'in:'.implode(',', array_keys(self::UNSEEN_CHANNELS))],
            'seen_channel' => ['sometimes', 'in:'.implode(',', array_keys(self::SEEN_CHANNELS))],
            'unseen_message' => ['sometimes', 'required', 'string', 'min:20', 'max:'.self::MESSAGE_MAX],
            'seen_message' => ['sometimes', 'required', 'string', 'min:20', 'max:'.self::MESSAGE_MAX],
            'lock_version' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public static function messages(): array
    {
        return [
            'first_days.*' => 'El primer paso va de 1 a 14 días después del envío.',
            'repeat_days.*' => 'Los días entre pasos van de 1 a 14.',
            'max_steps.*' => 'La cadencia tiene de 1 a 5 pasos.',
            'unseen_channel.*' => 'Elige el canal del recordatorio cuando el cliente no la vio.',
            'seen_channel.*' => 'Elige el canal del recordatorio cuando el cliente la vio.',
            'unseen_message.*' => 'Escribe el mensaje para quien no la vio, de 20 a '.self::MESSAGE_MAX.' caracteres.',
            'seen_message.*' => 'Escribe el mensaje para quien la vio y no responde, de 20 a '.self::MESSAGE_MAX.' caracteres.',
            '*.boolean' => 'Indica sí o no.',
        ];
    }

    public function save(array $data, User $actor, ?int $expected): array
    {
        return DB::transaction(function () use ($data, $actor, $expected): array {
            $row = DB::table('sys_settings')->where('section', self::SECTION)->lockForUpdate()->first(['lock_version']);

            if ($expected !== null && $row !== null) {
                IfMatch::assertMatches($expected, (int) $row->lock_version, 'El seguimiento de cotizaciones');
            }

            $before = $this->read();
            $after = self::merge([...$before, ...array_intersect_key($data, self::DEFAULTS)]);
            $changed = array_keys(array_filter(self::DEFAULTS, fn (mixed $value, string $key): bool => $before[$key] !== $after[$key], ARRAY_FILTER_USE_BOTH));

            if ($changed === []) {
                throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios que guardar.');
            }

            $this->settings->save(self::SECTION, $after, $actor);

            foreach ($changed as $key) {
                $this->audit->log('Configuración', self::SECTION.'.'.$key, 'actualizar', self::LABELS[$key].': '.self::audited($before[$key]), self::LABELS[$key].': '.self::audited($after[$key]), actor: $actor);
            }

            return $this->overview($actor);
        });
    }

    public static function merge(array $stored): array
    {
        $number = function (string $key) use ($stored): int {
            [$min, $max] = self::LIMITS[$key];
            $value = filter_var($stored[$key] ?? null, FILTER_VALIDATE_INT);

            return is_int($value) && $value >= $min && $value <= $max ? $value : self::DEFAULTS[$key];
        };
        $flag = fn (string $key): bool => array_key_exists($key, $stored) ? filter_var($stored[$key], FILTER_VALIDATE_BOOLEAN) : self::DEFAULTS[$key];
        $pick = fn (string $key, array $allowed): string => array_key_exists((string) ($stored[$key] ?? ''), $allowed) ? (string) $stored[$key] : self::DEFAULTS[$key];
        $text = fn (string $key): string => is_string($stored[$key] ?? null) && trim($stored[$key]) !== '' ? mb_substr(trim($stored[$key]), 0, self::MESSAGE_MAX) : self::DEFAULTS[$key];

        return [
            'enabled' => $flag('enabled'),
            'first_days' => $number('first_days'),
            'repeat_days' => $number('repeat_days'),
            'max_steps' => $number('max_steps'),
            'client_reminders' => $flag('client_reminders'),
            'unseen_channel' => $pick('unseen_channel', self::UNSEEN_CHANNELS),
            'seen_channel' => $pick('seen_channel', self::SEEN_CHANNELS),
            'unseen_message' => $text('unseen_message'),
            'seen_message' => $text('seen_message'),
        ];
    }

    private static function audited(mixed $value): string
    {
        return mb_strimwidth((string) TenantSettings::text($value), 0, 180, '…');
    }

    private static function options(array $catalog): array
    {
        return array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($catalog), $catalog);
    }
}
