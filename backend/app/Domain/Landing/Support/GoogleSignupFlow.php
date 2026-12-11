<?php

declare(strict_types=1);

namespace App\Domain\Landing\Support;

use App\Domain\Landing\Contracts\GoogleIdentity;
use App\Domain\Platform\Support\GoogleSignupSettings;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class GoogleSignupFlow
{
    public const STATE_MINUTES = 10;

    public const TICKET_MINUTES = 30;

    public function __construct(private readonly GoogleSignupSettings $settings, private readonly GoogleIdentity $identity) {}

    public function available(): bool
    {
        return $this->settings->ready();
    }

    public function start(string $plan, string $cycle): array
    {
        $this->ensureAvailable();
        $state = Str::random(40);
        $nonce = Str::random(32);
        Cache::put($this->stateKey($state), ['nonce' => $nonce, 'plan' => $plan, 'cycle' => $cycle], now()->addMinutes(self::STATE_MINUTES));

        return ['url' => $this->identity->authorizationUrl($this->settings->clientId(), $this->settings->redirectUri(), $state, $nonce)];
    }

    public function callback(string $code, string $state): array
    {
        $this->ensureAvailable();
        $pending = Cache::pull($this->stateKey($state));

        if (! is_array($pending)) {
            throw ApiException::unprocessable('GOOGLE_SIGNUP_EXPIRED', 'El ingreso con Google venció. Vuelve a intentarlo.');
        }

        $profile = $this->identity->exchange($code, $this->settings->clientId(), $this->settings->secret(), $this->settings->redirectUri(), (string) $pending['nonce']);

        if (! $profile['email_verified'] || ! filter_var($profile['email'], FILTER_VALIDATE_EMAIL)) {
            throw ApiException::unprocessable('GOOGLE_EMAIL_UNVERIFIED', 'Google no tiene verificado ese correo. Usa otra cuenta o completa el formulario.');
        }

        $ticket = Str::random(48);
        Cache::put($this->ticketKey($ticket), ['email' => $profile['email'], 'name' => mb_substr($profile['name'], 0, 150)], now()->addMinutes(self::TICKET_MINUTES));

        return ['ticket' => $ticket, 'plan' => $pending['plan'], 'cycle' => $pending['cycle']];
    }

    public function profile(string $ticket): array
    {
        $profile = Cache::get($this->ticketKey($ticket));

        if (! is_array($profile)) {
            throw ApiException::notFound('El ingreso con Google venció. Vuelve a intentarlo.');
        }

        return $profile;
    }

    public function verifiedEmail(?string $ticket, string $email): bool
    {
        if ($ticket === null || $ticket === '') {
            return false;
        }

        $profile = Cache::get($this->ticketKey($ticket));

        if (! is_array($profile) || mb_strtolower(trim($email)) !== $profile['email']) {
            throw ApiException::unprocessable('GOOGLE_SIGNUP_EXPIRED', 'El ingreso con Google venció o el correo no coincide. Vuelve a ingresar con Google.', ['field' => 'email']);
        }

        return true;
    }

    public function consume(string $ticket): void
    {
        Cache::forget($this->ticketKey($ticket));
        $this->settings->recordUse();
    }

    private function ensureAvailable(): void
    {
        if (! $this->available()) {
            throw ApiException::conflict('GOOGLE_SIGNUP_UNAVAILABLE', 'El alta con Google no está disponible. Completa el formulario.');
        }
    }

    private function stateKey(string $state): string
    {
        return 'landing-google:state:'.hash('sha256', $state);
    }

    private function ticketKey(string $ticket): string
    {
        return 'landing-google:ticket:'.hash('sha256', $ticket);
    }
}
