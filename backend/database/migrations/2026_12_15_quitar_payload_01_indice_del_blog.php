<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            drop index if exists uq_platform_blog_posts_payload_id;
            alter table platform_blog_posts drop constraint if exists ck_platform_blog_posts_2;
            alter table platform_blog_posts drop column if exists payload_id, drop column if exists synced_at;
            delete from platform_settings where key in ('payload_webhook', 'payload_webhook_activity');
            comment on table platform_blog_posts is '[Spec 22 §3.11, spec 24 §11] Artículos de los blogs de la plataforma. Se editan solo en la consola: Payload CMS se quitó el 15 de diciembre de 2026.';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table platform_blog_posts add column if not exists payload_id varchar(40), add column if not exists synced_at timestamptz;
            alter table platform_blog_posts drop constraint if exists ck_platform_blog_posts_2;
            alter table platform_blog_posts add constraint ck_platform_blog_posts_2 check (payload_id is null or synced_at is not null);
            create unique index if not exists uq_platform_blog_posts_payload_id on platform_blog_posts (payload_id) where payload_id is not null;
            comment on table platform_blog_posts is '[Spec 22 §3.11] [Fase 3] Artículos del blog SEO de la vitrina, enlazados a tours publicados.';
        SQL);
    }
};
