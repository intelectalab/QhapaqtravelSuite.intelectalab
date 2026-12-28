<?php

declare(strict_types=1);

use App\Domain\Booking\Support\PassengerDocument;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = [
        'ops_travel_doc_items' => ['trg_ops_travel_doc_items_updated_at', 'trg_ops_travel_doc_items_lock_version'],
        'crm_corporate_travelers' => ['trg_crm_corporate_travelers_updated_at'],
    ];

    public function up(): void
    {
        DB::statement('drop index if exists uq_crm_corporate_travelers_account_id_doc');
        DB::statement('alter table crm_corporate_travelers add column doc_hash varchar(64)');

        foreach (array_keys(self::TABLES) as $table) {
            DB::statement("alter table {$table} alter column doc_number type text");
        }

        $this->rewrite(fn (string $table, object $row): array => $table === 'crm_corporate_travelers'
            ? ['doc_number' => PassengerDocument::seal($row->doc_number), 'doc_hash' => PassengerDocument::fingerprint((string) $row->tenant_id, $row->doc_type, $row->doc_number)]
            : ['doc_number' => PassengerDocument::seal($row->doc_number, false)]);

        foreach (array_keys(self::TABLES) as $table) {
            DB::statement("alter table {$table} add constraint ck_{$table}_doc_number_sealed check (doc_number is null or doc_number like 'kc1:%')");
        }

        DB::statement('alter table crm_corporate_travelers add constraint ck_crm_corporate_travelers_doc_hash check ((doc_number is null) = (doc_hash is null))');
        DB::statement('create unique index uq_crm_corporate_travelers_account_id_doc on crm_corporate_travelers (tenant_id, account_id, doc_hash) where doc_hash is not null');
    }

    public function down(): void
    {
        DB::statement('drop index if exists uq_crm_corporate_travelers_account_id_doc');
        DB::statement('alter table crm_corporate_travelers drop constraint if exists ck_crm_corporate_travelers_doc_hash');

        foreach (array_keys(self::TABLES) as $table) {
            DB::statement("alter table {$table} drop constraint if exists ck_{$table}_doc_number_sealed");
        }

        $this->rewrite(fn (string $table, object $row): array => ['doc_number' => PassengerDocument::open($row->doc_number)]);
        DB::statement('alter table ops_travel_doc_items alter column doc_number type varchar(40)');
        DB::statement('alter table crm_corporate_travelers alter column doc_number type varchar(20)');
        DB::statement('alter table crm_corporate_travelers drop column doc_hash');
        DB::statement('create unique index uq_crm_corporate_travelers_account_id_doc on crm_corporate_travelers (tenant_id, account_id, doc_type, doc_number) where doc_number is not null');
    }

    private function rewrite(Closure $values): void
    {
        foreach (self::TABLES as $table => $triggers) {
            foreach ($triggers as $trigger) {
                DB::statement("alter table {$table} disable trigger {$trigger}");
            }

            DB::table($table)->whereNotNull('doc_number')->select(['id', 'tenant_id', 'doc_type', 'doc_number'])->orderBy('id')->chunkById(500, function ($rows) use ($table, $values): void {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update($values($table, $row));
                }
            });

            foreach ($triggers as $trigger) {
                DB::statement("alter table {$table} enable trigger {$trigger}");
            }
        }
    }
};
