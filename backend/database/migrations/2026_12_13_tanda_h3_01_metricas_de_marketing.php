<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SECTIONS = ['marketing'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table if not exists mkt_tracking_events (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                source varchar(12) not null check (source in ('campaign', 'automation', 'recovery')),
                message_id uuid not null,
                event varchar(12) not null check (event in ('open', 'click', 'delivery', 'bounce', 'complaint')),
                link_index smallint,
                automated boolean not null default false,
                origin varchar(12) not null default 'propio' check (origin in ('propio', 'proveedor')),
                detail varchar(300),
                occurred_at timestamptz not null default now(),
                constraint pk_mkt_tracking_events primary key (id),
                constraint fk_mkt_tracking_events_tenant_id foreign key (tenant_id) references tenants (id)
            );
            create index if not exists ix_mkt_tracking_events_message on mkt_tracking_events (tenant_id, source, message_id, event);
            select app_enable_tenant_rls('mkt_tracking_events');
            comment on table mkt_tracking_events is '[Tanda 13-dic H3] Cada apertura, clic, entrega, rebote o queja de un correo de campaña, automatización o recuperación. Las fechas de primera apertura y primer clic siguen en cada mensaje; esta tabla da los totales.';

            create table if not exists mkt_email_blocks (
                id uuid not null default app_uuid_v7(),
                tenant_id uuid not null default app_current_tenant_id(),
                address varchar(160) not null,
                reason varchar(20) not null check (reason in ('rebote', 'rebotes_temporales', 'queja')),
                soft_bounces smallint not null default 0,
                blocked_at timestamptz,
                detail varchar(300),
                last_event_at timestamptz not null default now(),
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_mkt_email_blocks primary key (id),
                constraint fk_mkt_email_blocks_tenant_id foreign key (tenant_id) references tenants (id)
            );
            create unique index if not exists uq_mkt_email_blocks_tenant_address on mkt_email_blocks (tenant_id, lower(address));
            select app_enable_tenant_rls('mkt_email_blocks');
            comment on table mkt_email_blocks is '[Tanda 13-dic H3] Direcciones que no reciben correos de marketing: rebote definitivo, varios rebotes temporales seguidos o queja por correo no deseado. Sin blocked_at solo lleva la cuenta de rebotes temporales.';

            alter table mkt_automation_enrollments add column if not exists address varchar(160);
            alter table mkt_automation_enrollments add column if not exists provider_message_id varchar(120);
            alter table mkt_automation_enrollments add column if not exists delivery_status varchar(12);
            alter table mkt_automation_enrollments drop constraint if exists ck_mkt_automation_enrollments_delivery;
            alter table mkt_automation_enrollments add constraint ck_mkt_automation_enrollments_delivery check (delivery_status is null or delivery_status in ('enviado', 'entregado', 'rebotado', 'fallido'));
            alter table mkt_automation_enrollments add column if not exists sent_at timestamptz;
            alter table mkt_automation_enrollments add column if not exists delivered_at timestamptz;
            alter table mkt_automation_enrollments add column if not exists opened_at timestamptz;
            alter table mkt_automation_enrollments add column if not exists clicked_at timestamptz;
            alter table mkt_automation_enrollments add column if not exists links jsonb;
            alter table mkt_automation_enrollments add column if not exists error varchar(500);
            create index if not exists ix_mkt_automation_enrollments_provider_message_id on mkt_automation_enrollments (provider_message_id) where provider_message_id is not null;
            comment on column mkt_automation_enrollments.delivery_status is '[Tanda 13-dic H3] Estado de entrega del mensaje de la automatización (enviado, entregado, rebotado o fallido). Vacío en los envíos anteriores a la medición por mensaje.';
            comment on column mkt_automation_enrollments.links is '[Tanda 13-dic H3] Enlaces del mensaje enviado, en orden; el clic firmado redirige solo a uno de ellos.';

            alter table mkt_recovery_attempts add column if not exists provider_message_id varchar(120);
            alter table mkt_recovery_attempts add column if not exists delivered_at timestamptz;
            alter table mkt_recovery_attempts add column if not exists opened_at timestamptz;
            alter table mkt_recovery_attempts add column if not exists clicked_at timestamptz;
            alter table mkt_recovery_attempts add column if not exists bounced_at timestamptz;
            alter table mkt_recovery_attempts add column if not exists links jsonb;
            create index if not exists ix_mkt_recovery_attempts_provider_message_id on mkt_recovery_attempts (provider_message_id) where provider_message_id is not null;
            comment on column mkt_recovery_attempts.links is '[Tanda 13-dic H3] Enlaces del mensaje de recuperación, en orden; el clic firmado redirige solo a uno de ellos.';

            create index if not exists ix_mkt_campaign_recipients_provider_message_id on mkt_campaign_recipients (provider_message_id) where provider_message_id is not null;
            SQL);

        $this->sections(fn (array $sections): array => array_values(array_unique([...$sections, ...self::SECTIONS])));
    }

    public function down(): void
    {
        DB::table('sys_settings')->whereIn('section', self::SECTIONS)->delete();
        $this->sections(fn (array $sections): array => array_values(array_diff($sections, self::SECTIONS)));

        DB::unprepared(<<<'SQL'
            drop index if exists ix_mkt_campaign_recipients_provider_message_id;
            drop index if exists ix_mkt_recovery_attempts_provider_message_id;
            alter table mkt_recovery_attempts drop column if exists links;
            alter table mkt_recovery_attempts drop column if exists bounced_at;
            alter table mkt_recovery_attempts drop column if exists clicked_at;
            alter table mkt_recovery_attempts drop column if exists opened_at;
            alter table mkt_recovery_attempts drop column if exists delivered_at;
            alter table mkt_recovery_attempts drop column if exists provider_message_id;
            drop index if exists ix_mkt_automation_enrollments_provider_message_id;
            alter table mkt_automation_enrollments drop constraint if exists ck_mkt_automation_enrollments_delivery;
            alter table mkt_automation_enrollments drop column if exists error;
            alter table mkt_automation_enrollments drop column if exists links;
            alter table mkt_automation_enrollments drop column if exists clicked_at;
            alter table mkt_automation_enrollments drop column if exists opened_at;
            alter table mkt_automation_enrollments drop column if exists delivered_at;
            alter table mkt_automation_enrollments drop column if exists sent_at;
            alter table mkt_automation_enrollments drop column if exists delivery_status;
            alter table mkt_automation_enrollments drop column if exists provider_message_id;
            alter table mkt_automation_enrollments drop column if exists address;
            drop table if exists mkt_email_blocks;
            drop table if exists mkt_tracking_events;
            SQL);
    }

    private function sections(callable $change): void
    {
        $definition = (string) (DB::selectOne("select pg_get_constraintdef(oid) as definition from pg_constraint where conname = 'sys_settings_section_check'")->definition ?? '');
        preg_match_all("/'([a-z_]+)'/", $definition, $found);
        $list = implode(', ', array_map(fn (string $section): string => "'{$section}'", $change($found[1])));

        DB::unprepared("alter table sys_settings drop constraint if exists sys_settings_section_check; alter table sys_settings add constraint sys_settings_section_check check (section in ({$list}));");
    }
};
