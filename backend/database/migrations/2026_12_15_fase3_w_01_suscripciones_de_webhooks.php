<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("alter table integration_webhooks add column if not exists origin varchar(20) not null default 'panel'");
        DB::statement('alter table integration_webhooks drop constraint if exists ck_integration_webhooks_origin');
        DB::statement("alter table integration_webhooks add constraint ck_integration_webhooks_origin check (origin in ('panel', 'api', 'zapier', 'make'))");
        DB::statement('alter table integration_webhooks add column if not exists api_key_id uuid');
        DB::statement('alter table integration_webhooks add column if not exists oauth_client_id uuid');
        DB::statement('create index if not exists ix_integration_webhooks_api_key_id on integration_webhooks (tenant_id, api_key_id) where api_key_id is not null');
        DB::statement('create index if not exists ix_integration_webhooks_oauth_client_id on integration_webhooks (tenant_id, oauth_client_id) where oauth_client_id is not null');
        DB::statement("comment on column integration_webhooks.origin is '[Fase 3 W, incidencia 32] Quién creó el webhook: panel, api (suscripción REST hook), zapier o make.'");
        DB::statement("comment on column integration_webhooks.api_key_id is '[Fase 3 W, incidencia 32] Clave de API que suscribió el webhook; si se revoca o vence, deja de recibir eventos.'");
        DB::statement("comment on column integration_webhooks.oauth_client_id is '[Fase 3 W, incidencia 32] Aplicación OAuth que suscribió el webhook; si se revoca, deja de recibir eventos.'");
    }

    public function down(): void
    {
        DB::statement('drop index if exists ix_integration_webhooks_oauth_client_id');
        DB::statement('drop index if exists ix_integration_webhooks_api_key_id');
        DB::statement('alter table integration_webhooks drop constraint if exists ck_integration_webhooks_origin');
        DB::statement('alter table integration_webhooks drop column if exists oauth_client_id');
        DB::statement('alter table integration_webhooks drop column if exists api_key_id');
        DB::statement('alter table integration_webhooks drop column if exists origin');
    }
};
