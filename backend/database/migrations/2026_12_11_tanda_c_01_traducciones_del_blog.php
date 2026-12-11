<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table platform_blog_post_translations (
                id uuid not null default app_uuid_v7(),
                post_id uuid not null,
                locale varchar(5) not null check (locale in ('en', 'pt')),
                title varchar(200) not null,
                excerpt varchar(320) not null,
                body text,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_platform_blog_post_translations primary key (id),
                constraint fk_platform_blog_post_translations_post foreign key (post_id) references platform_blog_posts (id) on delete cascade,
                constraint fk_platform_blog_post_translations_user foreign key (updated_by) references platform_users (id) on delete set null
            );
            create unique index uq_platform_blog_post_translations_locale on platform_blog_post_translations (post_id, locale);
            comment on table platform_blog_post_translations is '[Propia] Traducciones al inglés y al portugués de los artículos del blog de KipuControl y de Rutas Libres. El español sigue en platform_blog_posts y es el idioma por defecto.';

            alter table platform_blog_post_translations disable row level security;
            revoke all on platform_blog_post_translations from app_role;
            grant select, insert, update, delete on platform_blog_post_translations to platform_role;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('drop table if exists platform_blog_post_translations;');
    }
};
