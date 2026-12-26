<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("alter table platform_users add column if not exists preferences jsonb not null default '{}'::jsonb");
    }

    public function down(): void
    {
        DB::statement('alter table platform_users drop column if exists preferences');
    }
};
