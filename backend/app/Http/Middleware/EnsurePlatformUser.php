<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Iam\Models\AccessToken;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Support\PlatformAccess;
use App\Domain\Shared\Errors\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePlatformUser
{
    public const DEFAULT_PERMISSION = 'admin.tenant.manage';

    public const OPEN_ROUTES = ['platform.me', 'platform.me.preferences.update', 'platform.help.screen', 'platform.notifications.index', 'platform.notifications.read-all'];

    public function handle(Request $request, Closure $next, string $stage = 'verified', ?string $permission = null): Response
    {
        $user = call_user_func($request->getUserResolver());

        if (! $user instanceof PlatformUser) {
            throw ApiException::forbidden('PLATFORM_ONLY', 'Esta sección es solo para la administración de la plataforma.');
        }

        $token = $user->currentAccessToken();

        if ($stage === 'verified' && (! $token instanceof AccessToken || ! $token->isMfaVerified())) {
            throw ApiException::forbidden('MFA_REQUIRED', 'Falta confirmar el código de verificación en dos pasos.');
        }

        $required = $permission ?? ($stage === 'verified' ? $this->defaultPermission($request) : null);

        if ($required !== null && ! $user->hasPlatformPermission($required)) {
            $alternatives = $required === self::DEFAULT_PERMISSION ? PlatformAccess::grantsFor($request->route()?->getName()) : [];

            if (array_intersect($alternatives, $user->platformPermissions()) === []) {
                throw ApiException::forbidden('FORBIDDEN', 'Tu usuario de plataforma no tiene permiso para esta acción.', [$required, ...$alternatives]);
            }
        }

        return $next($request);
    }

    private function defaultPermission(Request $request): ?string
    {
        $route = $request->route();

        if ($route === null || in_array($route->getName(), self::OPEN_ROUTES, true)) {
            return null;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && preg_match('/^(platform\.user|'.preg_quote(self::class, '/').'):[a-z]+,/', $middleware) === 1) {
                return null;
            }
        }

        return self::DEFAULT_PERMISSION;
    }
}
