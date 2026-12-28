<?php

declare(strict_types=1);

namespace App\Domain\Iam\Support;

use App\Domain\Shared\Errors\ApiException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PasswordResetTokens
{
    public const MINUTES = 60;

    private const CONSOLE_PREFIX = 'consola:';

    public static function consoleKey(string $email): string
    {
        return self::CONSOLE_PREFIX.$email;
    }

    public function issue(string $key): string
    {
        $token = Str::random(64);
        $this->db()->table('password_reset_tokens')->updateOrInsert(['email' => $key], ['token' => hash('sha256', $token), 'created_at' => now()]);

        return $token;
    }

    public function matches(string $key, string $token): bool
    {
        $stored = $this->row($key)->value('token');

        return is_string($stored) && hash_equals($stored, hash('sha256', $token));
    }

    public function ensureValid(string $key, string $token): void
    {
        if (! $this->matches($key, $token)) {
            throw self::invalid();
        }

        $createdAt = $this->row($key)->value('created_at');

        if ($createdAt === null || Carbon::parse($createdAt)->addMinutes(self::MINUTES)->isPast()) {
            $this->forget($key);
            throw ApiException::unprocessable('RESET_TOKEN_EXPIRED', 'El enlace venció. Pide uno nuevo para restablecer tu contraseña.');
        }
    }

    public function forget(string $key): void
    {
        $this->row($key)->delete();
    }

    public static function link(string $token, string $email): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/restablecer/'.$token.'?email='.rawurlencode($email);
    }

    public static function invalid(): ApiException
    {
        return ApiException::unprocessable('RESET_TOKEN_INVALID', 'El enlace para restablecer la contraseña no es válido o ya se usó. Pide uno nuevo.');
    }

    private function row(string $key): Builder
    {
        return $this->db()->table('password_reset_tokens')->where('email', $key);
    }

    private function db(): ConnectionInterface
    {
        return DB::connection('pgsql_platform');
    }
}
