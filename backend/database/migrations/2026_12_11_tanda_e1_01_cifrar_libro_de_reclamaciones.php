<?php

declare(strict_types=1);

use App\Domain\Crm\Support\ClaimText;
use App\Domain\Inbox\Support\MessageCipher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHUNK = 200;

    public function up(): void
    {
        DB::statement('alter table crm_cases alter column subject type text');
        $this->transform(fn (string $value): string => MessageCipher::seal($value), fn (string $value): bool => ! MessageCipher::sealed($value));
    }

    public function down(): void
    {
        $this->transform(fn (string $value, string $column): string => $column === 'subject' ? mb_substr(MessageCipher::open($value), 0, MessageCipher::LABEL_MAX) : MessageCipher::open($value), fn (string $value): bool => MessageCipher::sealed($value));
        DB::statement('alter table crm_cases alter column subject type varchar(200)');
    }

    private function transform(Closure $transform, Closure $applies): void
    {
        $db = DB::connection();
        $db->table('crm_cases')->where('is_book', true)->select(['id', ...ClaimText::COLUMNS])->orderBy('id')->chunkById(self::CHUNK, function ($rows) use ($db, $transform, $applies): void {
            foreach ($rows as $row) {
                $values = [];

                foreach (ClaimText::COLUMNS as $column) {
                    $value = $row->{$column};

                    if ($value !== null && $applies((string) $value)) {
                        $values[$column] = $transform((string) $value, $column);
                    }
                }

                if ($values !== []) {
                    $db->table('crm_cases')->where('id', $row->id)->update($values);
                }
            }
        });
    }
};
