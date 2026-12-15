<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table ops_sync_actions drop constraint if exists ops_sync_actions_action_type_check;
            alter table ops_sync_actions add constraint ops_sync_actions_action_type_check check (action_type in ('confirm', 'start', 'checkin', 'checkin_undo', 'checkin_all', 'evidence', 'incident', 'finish', 'checkin_scan', 'advance_expense'));
            comment on constraint ops_sync_actions_action_type_check on ops_sync_actions is '[Incidencia 21, fase 4 O] Suma advance_expense: el guía rinde un gasto de su viático desde la app, también sin conexión.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            delete from ops_sync_actions where action_type = 'advance_expense';
            alter table ops_sync_actions drop constraint if exists ops_sync_actions_action_type_check;
            alter table ops_sync_actions add constraint ops_sync_actions_action_type_check check (action_type in ('confirm', 'start', 'checkin', 'checkin_undo', 'checkin_all', 'evidence', 'incident', 'finish', 'checkin_scan'));
        SQL);
    }
};
