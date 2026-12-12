<?php

declare(strict_types=1);

use App\Domain\Crm\Support\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = [
        'crm_leads' => ['trg_crm_leads_lock_version', 'trg_crm_leads_updated_at', 'trg_crm_leads_person_name'],
        'crm_clients' => ['trg_crm_clients_updated_at', 'trg_crm_clients_person_name'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $triggers) {
            DB::statement("alter table {$table} alter column phone_norm type varchar(16)");
            $this->recompute($table, $triggers, fn (?string $phone): ?string => PhoneNumber::e164($phone));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $triggers) {
            $this->recompute($table, $triggers, function (?string $phone): ?string {
                $digits = (string) preg_replace('/\D/', '', (string) $phone);

                return $digits === '' ? null : substr($digits, -9);
            });
            DB::statement("alter table {$table} alter column phone_norm type varchar(9)");
        }
    }

    private function recompute(string $table, array $triggers, Closure $normalize): void
    {
        foreach ($triggers as $trigger) {
            DB::statement("alter table {$table} disable trigger {$trigger}");
        }

        DB::table($table)->whereNotNull('phone')->select(['id', 'phone', 'phone_norm'])->orderBy('id')->chunkById(500, function ($rows) use ($table, $normalize): void {
            foreach ($rows as $row) {
                $value = $normalize($row->phone);

                if ($value !== $row->phone_norm) {
                    DB::table($table)->where('id', $row->id)->update(['phone_norm' => $value]);
                }
            }
        });

        foreach ($triggers as $trigger) {
            DB::statement("alter table {$table} enable trigger {$trigger}");
        }
    }
};
