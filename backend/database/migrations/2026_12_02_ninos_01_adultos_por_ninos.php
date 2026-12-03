<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table catalog_pax_rules
                add column if not exists children_ratio_enabled boolean not null default true,
                add column if not exists adults_per_children smallint not null default 1;

            alter table catalog_pax_rules drop constraint if exists ck_catalog_pax_rules_adults_per_children;
            alter table catalog_pax_rules add constraint ck_catalog_pax_rules_adults_per_children check (adults_per_children between 1 and 10);

            comment on column catalog_pax_rules.children_ratio_enabled is 'Exige un mínimo de adultos según la cantidad de niños (R-CHILD-PER-ADULT por producto). Apagado, el producto no limita niños por adulto.';
            comment on column catalog_pax_rules.adults_per_children is 'Adultos exigidos por cada grupo de max_children_per_adult niños: 2 y 5 significa mínimo 2 adultos por cada 5 niños. Con 1 equivale a la regla clásica de niños por adulto.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table catalog_pax_rules drop constraint if exists ck_catalog_pax_rules_adults_per_children;
            alter table catalog_pax_rules
                drop column if exists adults_per_children,
                drop column if exists children_ratio_enabled;
            SQL);
    }
};
