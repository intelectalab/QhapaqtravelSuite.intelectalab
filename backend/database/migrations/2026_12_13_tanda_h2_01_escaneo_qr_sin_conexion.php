<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table ops_sync_actions drop constraint if exists ops_sync_actions_action_type_check');
        DB::statement("alter table ops_sync_actions add constraint ops_sync_actions_action_type_check check (action_type in ('confirm', 'start', 'checkin', 'checkin_undo', 'checkin_all', 'evidence', 'incident', 'finish', 'checkin_scan'))");
    }

    public function down(): void
    {
        DB::statement("delete from ops_sync_actions where action_type = 'checkin_scan'");
        DB::statement('alter table ops_sync_actions drop constraint if exists ops_sync_actions_action_type_check');
        DB::statement("alter table ops_sync_actions add constraint ops_sync_actions_action_type_check check (action_type in ('confirm', 'start', 'checkin', 'checkin_undo', 'checkin_all', 'evidence', 'incident', 'finish'))");
    }
};
