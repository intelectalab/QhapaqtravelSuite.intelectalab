<?php

declare(strict_types=1);

namespace App\Domain\Growth\Whatsapp;

use App\Domain\Inbox\Support\WhatsappAccounts;
use App\Domain\Integrations\Contracts\WhatsappCloud;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Marketing\Support\SandboxTemplateReviewer;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class TemplateSubmission
{
    public const EXAMPLES = [
        'nombre' => 'Ana Quispe',
        'cliente' => 'Ana Quispe',
        'pasajero' => 'Ana Quispe',
        'agencia' => 'Andes Travel',
        'codigo' => 'RES-2026-000123',
        'reserva' => 'RES-2026-000123',
        'cotizacion' => 'COT-2026-00190',
        'enlace' => 'https://andes.kipucontrol.com/c/abc123',
        'link' => 'https://andes.kipucontrol.com/pagar/abc123',
        'monto' => 'S/ 450.00',
        'saldo' => 'S/ 450.00',
        'fecha' => '15/12/2026',
        'hora' => '08:30',
        'tour' => 'Valle Sagrado',
        'producto' => 'Valle Sagrado',
        'guia' => 'Wilber Condori',
        'mensaje' => 'Tu recojo de mañana es a las 08:30 en el hotel.',
    ];

    public function __construct(
        private readonly WhatsappCloud $cloud,
        private readonly WhatsappAccounts $accounts,
        private readonly SandboxTemplateReviewer $sandbox,
    ) {}

    public static function real(): bool
    {
        return (string) config('integrations.drivers.whatsapp', 'fake') !== 'fake';
    }

    public static function examples(array $variables): array
    {
        $examples = [];

        foreach ($variables as $variable) {
            $examples[(string) $variable] = self::EXAMPLES[(string) $variable] ?? 'Ejemplo de '.str_replace('_', ' ', (string) $variable);
        }

        return $examples;
    }

    public function submit(string $accountId, string $name, string $lang, string $category, string $body, array $variables, ?string $providerId): AdapterResult
    {
        if (! self::real()) {
            return $this->sandbox->submit($name, $category, $body, $providerId);
        }

        $account = DB::table('collab_channel_accounts')->where('id', $accountId)->first();
        $waba = $this->accounts->waba($account);
        $token = (string) ($this->accounts->credentials($account)['access_token'] ?? '');

        if ($this->accounts->connected($account) === null || blank($waba) || $token === '') {
            throw ApiException::unprocessable('WA-TEMPLATE-01', 'Conecta tu número de WhatsApp con su cuenta de WhatsApp Business para enviar plantillas a revisión de Meta.');
        }

        $result = $this->cloud->submitTemplate((string) $waba, $token, $name, $lang, $category, $body, self::examples($variables));

        if (! $result->ok) {
            throw ApiException::unprocessable('WA-TEMPLATE-02', (string) $result->message);
        }

        return $result;
    }
}
