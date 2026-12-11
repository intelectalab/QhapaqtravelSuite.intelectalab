<?php

declare(strict_types=1);

namespace App\Domain\Portal\Http\Controllers;

use App\Domain\Crm\Support\ClientLocale;
use App\Domain\Iam\Models\User;
use App\Domain\Portal\Support\PortalAccount;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PortalLocaleController
{
    public function show(Request $request, ClientLocale $locales): JsonResponse
    {
        $account = $this->account($request);

        return response()->json(['data' => $this->payload($account, $locales)]);
    }

    public function update(Request $request, ClientLocale $locales, AuditLogger $audit): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate(['locale' => ['required', Rule::in(ClientLocale::LOCALES)]], ['locale.*' => 'Elige español o inglés.']);
        $before = DB::table('crm_clients')->where('id', $account->client->id)->value('preferred_locale');

        if ($before === $data['locale']) {
            throw ApiException::unprocessable('CFG-BR-01', 'No hay cambios para guardar.');
        }

        DB::table('crm_clients')->where('id', $account->client->id)->update(['preferred_locale' => $data['locale'], 'updated_at' => now()]);
        $audit->log('Cliente', (string) $account->client->code, 'cambiar_idioma', $before === null ? null : ClientLocale::MODES[$before], ClientLocale::MODES[$data['locale']].' · desde el portal');

        return response()->json(['data' => $this->payload($account, $locales)]);
    }

    private function payload(PortalAccount $account, ClientLocale $locales): array
    {
        $preferred = DB::table('crm_clients')->where('id', $account->client->id)->value('preferred_locale');

        return ['locale' => $locales->forClient((string) $account->client->id), 'preferred' => $preferred, 'locales' => ClientLocale::LOCALES];
    }

    private function account(Request $request): PortalAccount
    {
        $user = $request->user();
        assert($user instanceof User);

        return PortalAccount::of($user);
    }
}
