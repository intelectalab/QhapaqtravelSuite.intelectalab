<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table platform_blog_images drop constraint if exists platform_blog_images_site_check;
            alter table platform_blog_images add constraint platform_blog_images_site_check check (site in ('kipucontrol', 'rutaslibres', 'landing'));
            comment on table platform_blog_images is '[Propia] Imágenes que sube la consola: artículos de los blogs (kipucontrol, rutaslibres) y fotos de la web pública (landing).';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            delete from platform_blog_images where site = 'landing';
            alter table platform_blog_images drop constraint if exists platform_blog_images_site_check;
            alter table platform_blog_images add constraint platform_blog_images_site_check check (site in ('kipucontrol', 'rutaslibres'));
            SQL);
    }
};
