<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TEXTS = [
        'booking_reservation_services' => 'name',
        'booking_reservations' => 'title',
    ];

    private const RULES = ['sys_booking_rule_catalog', 'sys_booking_rules'];

    public function up(): void
    {
        $this->rewrite("regexp_replace(regexp_replace(%s, '\((1) pax\)', '(\\1 pasajero)', 'g'), '\((\d+) pax\)', '(\\1 pasajeros)', 'g')", '\(\d+ pax\)');
        $this->renameRule('Marketplace entre agencias', 'Mercado entre agencias');
    }

    public function down(): void
    {
        $this->rewrite("regexp_replace(%s, '\((\d+) pasajeros?\)', '(\\1 pax)', 'g')", '\(\d+ pasajeros?\)');
        $this->renameRule('Mercado entre agencias', 'Marketplace entre agencias');
    }

    private function rewrite(string $expression, string $pattern): void
    {
        foreach (self::TEXTS as $table => $column) {
            $triggers = ["trg_{$table}_updated_at", "trg_{$table}_lock_version"];

            foreach ($triggers as $trigger) {
                DB::statement("alter table {$table} disable trigger {$trigger}");
            }

            DB::update("update {$table} set {$column} = left(".sprintf($expression, $column).", 200) where {$column} ~ '{$pattern}'");

            foreach ($triggers as $trigger) {
                DB::statement("alter table {$table} enable trigger {$trigger}");
            }
        }
    }

    private function renameRule(string $from, string $to): void
    {
        foreach (self::RULES as $table) {
            DB::table($table)->where('code', 'R-MARKETPLACE')->where('name', $from)->update(['name' => $to]);
        }
    }
};
