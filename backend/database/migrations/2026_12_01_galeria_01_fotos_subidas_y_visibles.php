<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table catalog_product_media
                add column if not exists is_visible boolean not null default true,
                add column if not exists file_disk varchar(40),
                add column if not exists file_path varchar(400),
                add column if not exists file_name varchar(200),
                add column if not exists mime varchar(40),
                add column if not exists size_bytes integer;

            alter table catalog_product_media drop constraint if exists ck_catalog_product_media_file;
            alter table catalog_product_media add constraint ck_catalog_product_media_file check ((file_path is null) = (file_disk is null) and (file_path is null or storage_path like 'upload:%'));

            create index if not exists ix_catalog_product_media_upload on catalog_product_media (tenant_id, storage_path) where file_path is not null;

            comment on column catalog_product_media.is_visible is 'Visible en la página pública del producto (carrusel del sitio, tarjetas, portal B2B). Las fotos ocultas solo se ven en la ficha interna.';
            comment on column catalog_product_media.file_disk is 'Disco donde se guardó la foto subida desde la ficha; nulo cuando la imagen es un enlace externo.';
            comment on column catalog_product_media.file_path is 'Ruta del archivo subido dentro del disco. storage_path guarda entonces upload:{uuid}, la clave pública de la foto.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop index if exists ix_catalog_product_media_upload;
            alter table catalog_product_media drop constraint if exists ck_catalog_product_media_file;
            alter table catalog_product_media
                drop column if exists size_bytes,
                drop column if exists mime,
                drop column if exists file_name,
                drop column if exists file_path,
                drop column if exists file_disk,
                drop column if exists is_visible;
            SQL);
    }
};
