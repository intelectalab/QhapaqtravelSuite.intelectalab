<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Platform\Support\SupportAccess;
use App\Domain\Shared\Errors\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSupportSessionLimits
{
    private const PERSONAL = ['me.mfa.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(...self::PERSONAL) && SupportAccess::token($request->user()) !== null) {
            throw ApiException::forbidden('SUPPORT_SESSION', 'Entraste como soporte: la verificación en dos pasos solo la cambia la propia persona.');
        }

        return $next($request);
    }
}
