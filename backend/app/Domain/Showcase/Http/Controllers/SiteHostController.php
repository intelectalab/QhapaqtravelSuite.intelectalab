<?php

declare(strict_types=1);

namespace App\Domain\Showcase\Http\Controllers;

use App\Domain\Shared\Errors\ApiException;
use App\Domain\Showcase\Support\SiteHosts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SiteHostController
{
    public function __invoke(Request $request, SiteHosts $hosts): JsonResponse
    {
        $host = SiteHosts::normalize((string) $request->query('host', ''));
        $site = $host !== '' && strlen($host) <= 253 ? $hosts->resolve($host) : null;

        if ($site === null) {
            throw ApiException::notFound('Ese dominio no está configurado para ninguna agencia.');
        }

        return response()->json(['data' => ['host' => $host, 'subdomain' => $site['subdomain'], 'purpose' => $site['purpose'], 'kind' => $site['kind']]]);
    }
}
