<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            update help_articles set status = 'archived', updated_at = now()
             where tenant_id is null and slug in ('plataforma-blog-payload', 'plataforma-integraciones-blog');
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            update help_articles set status = 'published', updated_at = now()
             where tenant_id is null and slug in ('plataforma-blog-payload', 'plataforma-integraciones-blog');
            SQL);
    }
};
