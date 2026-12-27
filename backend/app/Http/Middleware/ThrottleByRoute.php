<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

final class ThrottleByRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return sha1(implode('|', [
            parent::resolveRequestSignature($request),
            $route?->getName() ?? implode(',', $route?->methods() ?? []).' '.$route?->uri(),
        ]));
    }
}
