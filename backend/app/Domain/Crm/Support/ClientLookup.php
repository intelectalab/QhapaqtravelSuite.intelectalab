<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Iam\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ClientLookup
{
    private const LIMIT = 5;

    public function find(User $viewer, ?string $email, ?string $document, ?string $docType): array
    {
        $query = Portfolio::clients(DB::table('crm_clients'), $viewer)->whereNull('crm_clients.deleted_at');
        $email = Str::lower(trim((string) $email));
        $number = strtoupper((string) preg_replace('/\s+/', '', (string) $document));

        if ($email !== '') {
            $query->where('crm_clients.email_norm', $email);
        }

        if ($number !== '') {
            $query->where('crm_clients.doc_number', $number);
        }

        if ($number !== '' && $docType !== null && $docType !== '') {
            $query->where('crm_clients.doc_type', strtoupper($docType));
        }

        return $query->leftJoin('iam_users as u', 'u.id', '=', 'crm_clients.owner_id')->orderByDesc('crm_clients.created_at')->limit(self::LIMIT)
            ->get(['crm_clients.code', 'crm_clients.kind', 'crm_clients.name', 'crm_clients.given_names', 'crm_clients.paternal_surname', 'crm_clients.maternal_surname', 'crm_clients.doc_type', 'crm_clients.doc_number', 'crm_clients.email', 'crm_clients.phone', 'crm_clients.phone_norm', 'crm_clients.country', 'crm_clients.city', 'crm_clients.segment_code', 'crm_clients.created_at', 'u.name as owner_name'])
            ->map(fn (object $row): array => [
                'code' => $row->code,
                'kind' => $row->kind,
                'name' => $row->name,
                'given_names' => $row->given_names,
                'paternal_surname' => $row->paternal_surname,
                'maternal_surname' => $row->maternal_surname,
                'doc_type' => $row->doc_type,
                'doc_number' => $row->doc_number,
                'email' => $row->email,
                'phone' => $row->phone_norm ?? $row->phone,
                'country' => $row->country,
                'city' => $row->city,
                'segment' => $row->segment_code,
                'owner' => $row->owner_name,
                'created_at' => $row->created_at,
            ])->values()->all();
    }
}
