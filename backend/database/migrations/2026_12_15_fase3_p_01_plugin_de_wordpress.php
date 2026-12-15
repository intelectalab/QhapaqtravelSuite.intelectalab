<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table channel_widget_config add column if not exists plugin_key_hash char(64);
            alter table channel_widget_config add column if not exists plugin_key_hint varchar(8);
            alter table channel_widget_config add column if not exists plugin_key_created_at timestamptz;
            alter table channel_widget_config add column if not exists plugin_key_created_by uuid;
            create unique index if not exists ux_channel_widget_config_plugin_key_hash on channel_widget_config (plugin_key_hash) where plugin_key_hash is not null;
            comment on column channel_widget_config.plugin_key_hash is '[Ampliación v3.0] [Incidencia 30] SHA-256 de la clave de conexión del plugin de WordPress. La clave completa se muestra una sola vez al generarla; nula si la agencia no tiene una activa.';
            comment on column channel_widget_config.plugin_key_hint is '[Ampliación v3.0] Últimos cuatro caracteres de la clave de conexión de WordPress, para reconocerla en Canales › Integración web.';
            comment on column channel_widget_config.plugin_key_created_at is '[Ampliación v3.0] Momento en que se generó la clave de conexión de WordPress vigente.';
            comment on column channel_widget_config.plugin_key_created_by is '[Ampliación v3.0] Usuario que generó la clave de conexión de WordPress vigente.';

            alter table channel_widget_domains add column if not exists verify_method varchar(10);
            alter table channel_widget_domains add column if not exists plugin_version varchar(20);
            alter table channel_widget_domains add column if not exists plugin_seen_at timestamptz;
            alter table channel_widget_domains drop constraint if exists ck_channel_widget_domains_verify_method;
            alter table channel_widget_domains add constraint ck_channel_widget_domains_verify_method check (verify_method is null or verify_method in ('dns', 'plugin'));
            comment on column channel_widget_domains.verify_method is '[Ampliación v3.0] Cómo se verificó el dominio: dns (registro TXT) o plugin (el plugin de WordPress publicó el token y el servidor lo leyó). Nula mientras está pendiente.';
            comment on column channel_widget_domains.plugin_version is '[Ampliación v3.0] Versión del plugin de WordPress instalada en ese dominio, según su último contacto.';
            comment on column channel_widget_domains.plugin_seen_at is '[Ampliación v3.0] Último contacto del plugin de WordPress desde ese dominio (al conectar o al sincronizar cada día).';
            update channel_widget_domains set verify_method = 'dns' where status = 'verificado' and verify_method is null;

            create or replace function app_resolve_wordpress_key(p_hash char)
            returns uuid language sql stable security definer set search_path = public as $q$
              select w.tenant_id from channel_widget_config w
              join tenants t on t.id = w.tenant_id
              where w.plugin_key_hash = p_hash and t.status in ('activo', 'prueba')
            $q$;
            alter function app_resolve_wordpress_key(char) owner to platform_role;
            comment on function app_resolve_wordpress_key(char) is 'Plugin de WordPress: huella de la clave de conexión → agencia activa. La app calcula el SHA-256; la clave nunca viaja a la base.';

            create or replace function app_widget_domain_owner(p_domain varchar)
            returns uuid language sql stable security definer set search_path = public as $q$
              select d.tenant_id from channel_widget_domains d where d.domain = p_domain and d.status = 'verificado' limit 1
            $q$;
            alter function app_widget_domain_owner(varchar) owner to platform_role;
            comment on function app_widget_domain_owner(varchar) is 'Plugin de WordPress: agencia que ya tiene verificado un dominio del widget, para no dejar que otra lo tome.';
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop function if exists app_widget_domain_owner(varchar);
            drop function if exists app_resolve_wordpress_key(char);
            alter table channel_widget_domains drop constraint if exists ck_channel_widget_domains_verify_method;
            alter table channel_widget_domains drop column if exists plugin_seen_at;
            alter table channel_widget_domains drop column if exists plugin_version;
            alter table channel_widget_domains drop column if exists verify_method;
            drop index if exists ux_channel_widget_config_plugin_key_hash;
            alter table channel_widget_config drop column if exists plugin_key_created_by;
            alter table channel_widget_config drop column if exists plugin_key_created_at;
            alter table channel_widget_config drop column if exists plugin_key_hint;
            alter table channel_widget_config drop column if exists plugin_key_hash;
            SQL);
    }
};
