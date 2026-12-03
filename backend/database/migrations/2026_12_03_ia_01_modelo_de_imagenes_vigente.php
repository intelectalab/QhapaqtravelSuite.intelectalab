<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            update platform_settings
               set value = jsonb_set(value, '{image_model}', '"gpt-image-2"'), lock_version = lock_version + 1, updated_at = now()
             where key = 'openai' and value->>'image_model' = 'gpt-image-1';
            SQL);
    }

    public function down(): void {}
};
