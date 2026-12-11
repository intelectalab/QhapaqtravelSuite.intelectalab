<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table subscriptions add column if not exists price_locked_until date');
        DB::statement('alter table subscriptions add column if not exists locked_price_month numeric(12,2)');
        DB::statement('alter table subscriptions add column if not exists locked_price_year numeric(12,2)');
        DB::statement("do $$ begin
            if not exists (select 1 from pg_constraint where conname = 'ck_subscriptions_price_lock') then
                alter table subscriptions add constraint ck_subscriptions_price_lock check (price_locked_until is null or (locked_price_month is not null and locked_price_year is not null and locked_price_month >= 0 and locked_price_year >= 0));
            end if;
        end $$");
    }

    public function down(): void
    {
        DB::statement('alter table subscriptions drop constraint if exists ck_subscriptions_price_lock');
        DB::statement('alter table subscriptions drop column if exists locked_price_year');
        DB::statement('alter table subscriptions drop column if exists locked_price_month');
        DB::statement('alter table subscriptions drop column if exists price_locked_until');
    }
};
