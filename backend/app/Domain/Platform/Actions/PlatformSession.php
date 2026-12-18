<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Documents\Support\QrImage;
use App\Domain\Iam\Models\AccessToken;
use App\Domain\Iam\Support\LoginLockout;
use App\Domain\Iam\Support\MfaPolicy;
use App\Domain\Iam\Support\PasswordCheck;
use App\Domain\Iam\Support\TotpVerifier;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\ProductName;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

final class PlatformSession
{
    public const HOME = '/plataforma/inicio';

    private const CONNECTION = 'pgsql_platform';

    public function __construct(
        private readonly TotpVerifier $totp,
        private readonly AuditLogger $audit,
        private readonly LoginLockout $lockout,
        private readonly Google2FA $google2fa,
    ) {}

    public function owns(string $email): bool
    {
        return $this->find($email) !== null;
    }

    public function login(string $email, string $password): array
    {
        $lockKey = LoginLockout::platformKey($email);
        $this->lockout->ensureOpen($lockKey);
        $user = $this->find($email);

        if (! PasswordCheck::matches($password, $user === null ? null : (string) $user->password) || $user === null || ! $user->isActive()) {
            $this->log('Sesión de plataforma', Str::lower($email), 'login_fallido');
            $this->recordFailure($lockKey, Str::lower($email), null, $user);
            throw new ApiException(401, 'UNAUTHENTICATED', null, 'El correo o la contraseña no son correctos.');
        }

        $plain = Str::random(48);
        $withCode = ! $user->isMfaExempt() && ($user->roleName() === PlatformUser::SUPER_ADMIN || app(MfaPolicy::class)->platform()['console']);
        $token = $user->tokens()->create([
            'tenant_id' => null,
            'name' => 'plataforma',
            'token' => hash('sha256', $plain),
            'abilities' => $withCode ? ['mfa:verify'] : ['*'],
            'experience' => 'platform',
            'expires_at' => now()->addHours(8),
            'ip' => Request::ip(),
        ]);

        if (! $withCode) {
            $token->forceFill(['mfa_verified_at' => now()])->save();
            $this->lockout->clear($lockKey);
            $user->forceFill(['last_login_at' => now()])->save();
            $this->log('Sesión de plataforma', $user->email, 'login', after: $user->isMfaExempt() ? 'Sin código (cuenta exenta)' : 'Sin código', actor: $user);
        }

        return ['token' => $token->getKey().'|'.$plain, 'token_type' => 'Bearer', 'mfa_required' => $withCode, 'mfa_enrolled' => $user->hasMfa(), 'home' => $user->home()];
    }

    public function startMfaSetup(PlatformUser $user): array
    {
        $this->ensureNotEnrolled($user);
        $secret = $this->google2fa->generateSecretKey(32);
        Cache::put($this->pendingKey($user), Crypt::encryptString($secret), now()->addMinutes(15));

        $uri = $this->google2fa->getQRCodeUrl(ProductName::text('{producto}'), (string) $user->email, $secret);

        return ['secret' => $secret, 'otpauth_uri' => $uri, 'qr_data_uri' => QrImage::dataUri($uri, 5)];
    }

    public function confirmMfaSetup(PlatformUser $user, AccessToken $token, string $code): array
    {
        $this->ensureNotEnrolled($user);
        $pending = Cache::get($this->pendingKey($user));

        if (! is_string($pending)) {
            throw ApiException::unprocessable('MFA_NOT_STARTED', 'Vuelve a generar la clave para configurar la verificación en dos pasos.');
        }

        $step = $this->totp->verify(Crypt::decryptString($pending), $code, null);
        Cache::forget($this->pendingKey($user));
        Cache::put("mfa:platform:{$user->getKey()}:last_step", $step, now()->addMinutes(10));
        $user->forceFill(['mfa_secret' => Crypt::decryptString($pending), 'last_login_at' => now()])->save();
        $token->forceFill(['abilities' => ['*'], 'mfa_verified_at' => now()])->save();
        $this->log('Sesión de plataforma', (string) $user->email, 'configurar_mfa', null, 'TOTP', $user);

        return ['mfa_required' => false, 'home' => $user->home()];
    }

    private function ensureNotEnrolled(PlatformUser $user): void
    {
        if ($user->hasMfa()) {
            throw ApiException::conflict('MFA_ALREADY_ENROLLED', 'Tu cuenta ya tiene la verificación en dos pasos. Ingresa el código de tu aplicación.');
        }
    }

    private function pendingKey(PlatformUser $user): string
    {
        return "mfa:platform:{$user->getKey()}:pending";
    }

    public function verifyMfa(PlatformUser $user, AccessToken $token, string $code): array
    {
        if (! $user->hasMfa()) {
            throw ApiException::conflict('MFA_NOT_ENROLLED', 'Primero configura la verificación en dos pasos.');
        }

        $key = "mfa:platform:{$user->getKey()}:last_step";
        $lockKey = LoginLockout::platformKey((string) $user->email);
        $this->lockout->ensureOpen($lockKey);

        try {
            $last = Cache::get($key);
            $step = $this->totp->verify((string) $user->mfa_secret, $code, $last === null ? null : (int) $last);
        } catch (ApiException $invalid) {
            $this->log('Sesión de plataforma', $user->email, 'login_fallido', after: 'MFA', actor: $user);
            $this->recordFailure($lockKey, (string) $user->email, $user, $user);
            throw $invalid;
        }

        $this->lockout->clear($lockKey);
        Cache::put($key, $step, now()->addMinutes(10));
        $token->forceFill(['abilities' => ['*'], 'mfa_verified_at' => now()])->save();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->log('Sesión de plataforma', $user->email, 'login', after: 'MFA OK', actor: $user);

        return ['mfa_required' => false, 'home' => $user->home()];
    }

    private function recordFailure(string $lockKey, string $email, ?PlatformUser $actor = null, ?PlatformUser $owner = null): void
    {
        $this->lockout->fail($lockKey, fn () => $this->log('Sesión de plataforma', $email, 'cuenta_bloqueada', after: $this->lockout->minutes($lockKey).' min', actor: $actor), $owner?->email, $owner?->name);
    }

    public function logout(PlatformUser $user, AccessToken $token): void
    {
        $token->delete();
        $this->log('Sesión de plataforma', $user->email, 'logout', actor: $user);
    }

    private function find(string $email): ?PlatformUser
    {
        return PlatformUser::query()->whereRaw('lower(email) = ?', [Str::lower(trim($email))])->first();
    }

    public function log(string $entity, string $entityId, string $action, ?string $before = null, ?string $after = null, ?PlatformUser $actor = null): void
    {
        $this->audit->log($entity, $entityId, $action, $before, $after, actor: $actor, connection: self::CONNECTION);
    }
}
