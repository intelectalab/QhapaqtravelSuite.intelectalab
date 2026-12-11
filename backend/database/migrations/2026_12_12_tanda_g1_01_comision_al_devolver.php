<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("alter table fin_treasury_settings add column if not exists refund_fee_mode varchar(20) not null default 'se_pierde'");
        DB::statement("do $$ begin
            if not exists (select 1 from pg_constraint where conname = 'ck_fin_treasury_settings_refund_fee_mode') then
                alter table fin_treasury_settings add constraint ck_fin_treasury_settings_refund_fee_mode check (refund_fee_mode in ('se_pierde', 'se_recupera'));
            end if;
        end $$");
    }

    public function down(): void
    {
        DB::statement('alter table fin_treasury_settings drop constraint if exists ck_fin_treasury_settings_refund_fee_mode');
        DB::statement('alter table fin_treasury_settings drop column if exists refund_fee_mode');
    }
};
