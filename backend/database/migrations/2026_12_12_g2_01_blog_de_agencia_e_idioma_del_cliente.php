<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists cms_categories (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                slug varchar(60) not null check (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
                name varchar(60) not null,
                name_en varchar(60),
                description varchar(200),
                sort_order smallint not null default 0,
                archived_at timestamptz,
                lock_version integer not null default 0,
                created_by uuid,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_cms_categories primary key (id),
                constraint fk_cms_categories_tenant_id foreign key (tenant_id) references tenants (id)
            );
            create unique index if not exists uq_cms_categories_tenant_id_slug_a on cms_categories (tenant_id, slug) where archived_at is null;
            create index if not exists ix_cms_categories_tenant_id_sort on cms_categories (tenant_id, sort_order, name);
            select app_enable_tenant_rls('cms_categories');
            comment on table cms_categories is '[Tanda 12-dic G2] Categorías del blog de cada agencia (Canales › Blog). El nombre en inglés es opcional; sin él, el sitio en inglés muestra el nombre en español.';

            create table if not exists cms_content_translations (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                content_id uuid not null,
                locale varchar(5) not null check (locale in ('en')),
                title varchar(200) not null,
                seo_title varchar(60),
                seo_description varchar(160),
                body text,
                updated_by uuid,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_cms_content_translations primary key (id),
                constraint fk_cms_content_translations_tenant_id foreign key (tenant_id) references tenants (id),
                constraint fk_cms_content_translations_content foreign key (content_id) references cms_contents (id) on delete cascade
            );
            create unique index if not exists uq_cms_content_translations_locale on cms_content_translations (tenant_id, content_id, locale);
            select app_enable_tenant_rls('cms_content_translations');
            comment on table cms_content_translations is '[Tanda 12-dic G2] Traducciones de los artículos del blog de la agencia a los idiomas del sitio. El español sigue en cms_contents; un texto vacío muestra el español.';

            alter table cms_contents add column if not exists category_id uuid;
            alter table cms_contents drop constraint if exists fk_cms_contents_category_id;
            alter table cms_contents add constraint fk_cms_contents_category_id foreign key (category_id) references cms_categories (id) on delete set null;
            create index if not exists ix_cms_contents_category_id on cms_contents (category_id) where category_id is not null;
            comment on column cms_contents.category_id is '[Tanda 12-dic G2] Categoría del artículo del blog de la agencia (cms_categories).';

            alter table crm_clients add column if not exists preferred_locale varchar(2);
            alter table crm_clients drop constraint if exists ck_crm_clients_preferred_locale;
            alter table crm_clients add constraint ck_crm_clients_preferred_locale check (preferred_locale is null or preferred_locale in ('es', 'en'));
            comment on column crm_clients.preferred_locale is '[Tanda 12-dic G2] Idioma del cliente para el portal y los correos: el del sitio con que compró o el que elige en el portal. Vacío usa el ajuste de la agencia.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            alter table crm_clients drop constraint if exists ck_crm_clients_preferred_locale;
            alter table crm_clients drop column if exists preferred_locale;
            alter table cms_contents drop constraint if exists fk_cms_contents_category_id;
            drop index if exists ix_cms_contents_category_id;
            alter table cms_contents drop column if exists category_id;
            drop table if exists cms_content_translations;
            drop table if exists cms_categories;
            SQL);
    }
};
