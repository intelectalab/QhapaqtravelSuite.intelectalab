<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Fake;

use App\Domain\Integrations\Contracts\LandingChat;
use App\Domain\Integrations\Data\AdapterResult;
use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Landing\Support\LandingChatSettings;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Str;

final class FakeLandingChat implements LandingChat
{
    public function reply(array $conversation, array $knowledge): array
    {
        if (IntegrationReadiness::enforced()) {
            throw ApiException::conflict(LandingChatSettings::UNAVAILABLE, ProductName::text(LandingChatSettings::UNAVAILABLE_MESSAGE));
        }

        $last = Str::lower(Str::ascii((string) (collect($conversation)->last(fn (array $turn): bool => $turn['role'] === 'user')['text'] ?? '')));
        [$answer, $intent, $handoff] = match (true) {
            Str::contains($last, ['precio', 'plan', 'cuesta', 'costo']) => [$this->prices($knowledge), 'precios', false],
            Str::contains($last, 'demo') => ['Con gusto agendamos una demo guiada. Deja tus datos en el formulario del chat y el equipo comercial te escribe.', 'demo', false],
            Str::contains($last, ['ventas', 'asesor', 'persona', 'humano']) => ['Te paso con una persona del equipo comercial.', 'persona', true],
            default => ['No encontré esa información publicada. Si quieres, te paso con una persona del equipo comercial.', 'informacion', true],
        };

        return ['answer' => $answer, 'intent' => $intent, 'handoff' => $handoff, 'model' => 'kipu-fake-chat-1', 'tokens_in' => (int) ceil(mb_strlen($last) / 4), 'tokens_out' => (int) ceil(mb_strlen($answer) / 4), 'cost' => '0'];
    }

    public function provider(): string
    {
        return 'fake';
    }

    public function healthcheck(): AdapterResult
    {
        return IntegrationReadiness::enforced() ? AdapterResult::permanent(ProductName::text(LandingChatSettings::UNAVAILABLE_MESSAGE)) : AdapterResult::success('ok', null, ['simulated' => true]);
    }

    private function prices(array $knowledge): string
    {
        $lines = collect($knowledge['planes'] ?? [])->map(fn (array $plan): string => '- '.$plan['nombre'].': S/ '.number_format((float) $plan['precio_mensual'], 2).' al mes')->implode("\n");

        return "Estos son los planes vigentes, en soles y sin IGV:\n".$lines;
    }
}
