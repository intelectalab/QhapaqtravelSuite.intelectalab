<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table channel_ota_connections alter column public_token set default substr(md5(gen_random_uuid()::text || clock_timestamp()::text), 1, 12);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('alter table channel_ota_connections alter column public_token drop default;');
    }
};
