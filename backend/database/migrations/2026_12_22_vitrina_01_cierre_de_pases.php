<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table platform_access_passes add column if not exists expired_on date');
    }

    public function down(): void
    {
        DB::statement('alter table platform_access_passes drop column if exists expired_on');
    }
};
