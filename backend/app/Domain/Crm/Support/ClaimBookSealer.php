<?php

declare(strict_types=1);

namespace App\Domain\Crm\Support;

use App\Domain\Inbox\Support\MessageCipher;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;

final class ClaimBookSealer
{
    private const CHUNK = 200;

    private const ENTITY = 'Libro de reclamaciones';

    public function run(Connection $db): array
    {
        return [
            'events' => $this->unlocked($db, 'crm_case_events', fn (): int => $this->events($db)),
            'responses' => $this->responses($db),
            'audits' => $this->unlocked($db, 'audit_events', fn (): int => $this->audits($db)),
        ];
    }

    private function events(Connection $db): int
    {
        $count = 0;
        $db->table('crm_case_events as e')->join('crm_cases as c', 'c.id', '=', 'e.case_id')
            ->where('c.is_book', true)->where('e.message', 'not like', MessageCipher::PREFIX.'%')
            ->select(['e.id', 'e.message'])
            ->chunkById(self::CHUNK, function (Collection $rows) use ($db, &$count): void {
                foreach ($rows as $row) {
                    $db->table('crm_case_events')->where('id', $row->id)->update(['message' => ClaimText::event((string) $row->message)]);
                    $count++;
                }
            }, 'e.id', 'id');

        return $count;
    }

    private function responses(Connection $db): int
    {
        $count = 0;
        $db->table('crm_cases')->where('is_book', true)->whereNotNull('response')
            ->whereRaw("coalesce(response::jsonb ->> 'sent_to', '') <> ''")
            ->whereRaw("(response::jsonb ->> 'sent_to') not like ?", [MessageCipher::PREFIX.'%'])
            ->select(['id', 'response'])
            ->chunkById(self::CHUNK, function (Collection $rows) use ($db, &$count): void {
                foreach ($rows as $row) {
                    $response = (array) json_decode((string) $row->response, true);
                    $db->table('crm_cases')->where('id', $row->id)->update(['response' => json_encode(ClaimText::sealResponse($response), JSON_UNESCAPED_UNICODE)]);
                    $count++;
                }
            });

        return $count;
    }

    private function audits(Connection $db): int
    {
        $count = 0;
        $rows = $db->table('audit_events')->where('entity', self::ENTITY)
            ->where(fn ($query) => $query->where('before_value', 'like', '%@%')->orWhere('after_value', 'like', '%@%')->orWhereRaw("diff::text like '%@%'"))
            ->get(['id', 'occurred_at', 'before_value', 'after_value', 'diff']);

        foreach ($rows as $row) {
            $values = array_filter([
                'before_value' => $row->before_value === null ? null : ClaimText::mask((string) $row->before_value),
                'after_value' => $row->after_value === null ? null : ClaimText::mask((string) $row->after_value),
                'diff' => $row->diff === null ? null : ClaimText::mask((string) $row->diff),
            ], fn (?string $value, string $column): bool => $value !== null && $value !== $row->{$column}, ARRAY_FILTER_USE_BOTH);

            if ($values !== []) {
                $db->table('audit_events')->where('id', $row->id)->where('occurred_at', $row->occurred_at)->update($values);
                $count++;
            }
        }

        return $count;
    }

    private function unlocked(Connection $db, string $table, Closure $work): int
    {
        $trigger = "trg_{$table}_append_only";
        $db->statement("alter table {$table} disable trigger {$trigger}");

        try {
            return $work();
        } finally {
            $db->statement("alter table {$table} enable trigger {$trigger}");
        }
    }
}
