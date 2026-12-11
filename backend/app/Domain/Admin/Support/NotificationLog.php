<?php

declare(strict_types=1);

namespace App\Domain\Admin\Support;

use App\Domain\Admin\Events\NotificationCreated;
use App\Domain\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class NotificationLog
{
    public function record(array $values): object
    {
        $id = (string) Str::uuid7();
        $next = (int) DB::table('notif_messages')->whereNotNull('code')->selectRaw("coalesce(max(nullif(substring(code from '(\\d+)$'), '')::bigint), 9000) as last")->value('last') + 1;

        DB::table('notif_messages')->insert([
            'id' => $id,
            'code' => "NTF-{$next}",
            'audience' => 'internal',
            'status' => 'enviado',
            'retries' => 0,
            'is_fallback' => false,
            'sent_at' => ($values['status'] ?? 'enviado') === 'enviado' ? now() : null,
            'created_at' => now(),
            ...$values,
        ]);

        $row = DB::table('notif_messages')->where('id', $id)->first();
        $this->announce($row);

        return $row;
    }

    private function announce(?object $row): void
    {
        $tenantId = app(TenantContext::class)->id();

        if ($row === null || $tenantId === null || $row->channel !== 'portal' || $row->recipient_user_id === null || config('broadcasting.default') === 'null') {
            return;
        }

        try {
            NotificationCreated::dispatch((string) $tenantId, (string) $row->recipient_user_id, (string) $row->code, (string) ($row->subject ?? ''), $row->event_code ?? null);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
