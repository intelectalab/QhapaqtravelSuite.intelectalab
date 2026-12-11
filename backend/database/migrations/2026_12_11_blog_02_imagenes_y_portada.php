<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table platform_blog_images (
                id uuid not null default app_uuid_v7(),
                site varchar(20) not null check (site in ('kipucontrol', 'rutaslibres')),
                file_name varchar(190) not null,
                mime varchar(40) not null check (mime in ('image/jpeg', 'image/png', 'image/webp')),
                size_bytes integer not null check (size_bytes > 0),
                width integer,
                height integer,
                storage_disk varchar(40) not null,
                storage_path varchar(300) not null,
                uploaded_by uuid,
                created_at timestamptz not null default now(),
                constraint pk_platform_blog_images primary key (id)
            );
            create index ix_platform_blog_images_site_created on platform_blog_images (site, created_at desc);
            comment on table platform_blog_images is '[Propia] Imágenes que la consola sube para los artículos del blog de KipuControl y de Rutas Libres (portada y dentro del texto como ![texto](imagen:id)).';

            alter table platform_blog_images disable row level security;
            revoke all on platform_blog_images from app_role;
            grant select, insert, update, delete on platform_blog_images to platform_role;

            alter table platform_blog_posts add column cover_image_id uuid, add column cover_alt varchar(200);
            alter table platform_blog_posts add constraint fk_platform_blog_posts_cover foreign key (cover_image_id) references platform_blog_images (id) on delete set null;
            comment on column platform_blog_posts.cover_image_id is '[Propia] Portada del artículo, de platform_blog_images.';

            alter table cms_contents add column cover_image_id uuid, add column cover_alt varchar(200);
            comment on column cms_contents.cover_image_id is '[Propia] Portada del artículo del blog de la agencia: una imagen de site_design_images.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table cms_contents drop column if exists cover_alt, drop column if exists cover_image_id;
            alter table platform_blog_posts drop constraint if exists fk_platform_blog_posts_cover;
            alter table platform_blog_posts drop column if exists cover_alt, drop column if exists cover_image_id;
            drop table if exists platform_blog_images;
            SQL);
    }
};
