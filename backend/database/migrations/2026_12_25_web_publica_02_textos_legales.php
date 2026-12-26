<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table platform_legal_versions (
                id uuid not null default app_uuid_v7(),
                document varchar(20) not null check (document in ('terminos', 'privacidad')),
                status varchar(20) not null default 'borrador' check (status in ('borrador', 'publicado', 'retirado')),
                version varchar(20),
                content jsonb not null,
                provisional boolean not null default false,
                kind varchar(20) check (kind in ('cambio', 'correccion')),
                note varchar(500),
                effective_on date,
                published_at timestamptz,
                published_by uuid,
                published_by_name varchar(160),
                withdrawn_at timestamptz,
                withdrawn_reason varchar(300),
                notified_at timestamptz,
                notified_tenants integer not null default 0,
                updated_by uuid,
                lock_version integer not null default 1,
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_platform_legal_versions primary key (id),
                constraint uq_platform_legal_versions_version unique (document, version),
                constraint ck_platform_legal_versions_published check (status = 'borrador' or (version is not null and kind is not null and note is not null and effective_on is not null and published_at is not null)),
                constraint ck_platform_legal_versions_withdrawn check (status <> 'retirado' or withdrawn_reason is not null)
            );
            create unique index uq_platform_legal_versions_draft on platform_legal_versions (document) where status = 'borrador';
            create index ix_platform_legal_versions_effective on platform_legal_versions (document, effective_on desc, published_at desc) where status = 'publicado';
            create trigger trg_platform_legal_versions_updated_at before update on platform_legal_versions for each row execute function app_set_updated_at();

            create or replace function platform_legal_versions_immutable() returns trigger language plpgsql as $fn$
            begin
                if old.status <> 'borrador' and (tg_op = 'DELETE' or (new.document, new.version, new.content, new.provisional, new.kind, new.note, new.effective_on, new.published_at)
                    is distinct from (old.document, old.version, old.content, old.provisional, old.kind, old.note, old.effective_on, old.published_at)) then
                    raise exception 'Una versión legal publicada no se modifica ni se borra.' using errcode = 'P0001';
                end if;
                return case when tg_op = 'DELETE' then old else new end;
            end
            $fn$;
            create trigger trg_platform_legal_versions_immutable before update or delete on platform_legal_versions for each row execute function platform_legal_versions_immutable();

            alter table platform_legal_versions disable row level security;
            revoke all on platform_legal_versions from app_role;
            grant select, insert, update, delete on platform_legal_versions to platform_role;

            comment on table platform_legal_versions is '[Propia] Versiones de los términos del servicio y la política de privacidad de la web del producto. Un borrador por documento; lo publicado es inmutable y sirve de prueba de lo que aceptó cada agencia.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop table if exists platform_legal_versions;
            drop function if exists platform_legal_versions_immutable();
            SQL);
    }
};
