<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = ['crm_opportunities', 'booking_reservations', 'channel_web_carts', 'channel_widget_handoffs', 'collab_conversations'];

    public function up(): void
    {
        DB::statement('alter table crm_leads add column if not exists attribution jsonb');
        DB::statement('alter table crm_leads drop column if exists utm_campaign');
        DB::statement("alter table crm_leads add column utm_campaign varchar(120) generated always as (left(attribution #>> '{last,campaign}', 120)) stored");
        DB::statement('create index if not exists ix_crm_leads_utm_campaign on crm_leads (tenant_id, utm_campaign) where utm_campaign is not null');
        DB::statement("comment on column crm_leads.attribution is '[Fase 1 A, incidencia 34] Origen del lead: primer y último contacto con fuente, medio, campaña, término y contenido.'");
        DB::statement("comment on column crm_leads.utm_campaign is '[Fase 1 A, incidencia 34] Campaña del último contacto, generada desde attribution.'");

        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} add column if not exists attribution jsonb");
            DB::statement("comment on column {$table}.attribution is '[Fase 1 A, incidencia 34] Origen heredado del lead o capturado en el sitio: primer y último contacto.'");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} drop column if exists attribution");
        }

        DB::statement('drop index if exists ix_crm_leads_utm_campaign');
        DB::statement('alter table crm_leads drop column if exists utm_campaign');
        DB::statement('alter table crm_leads drop column if exists attribution');
        DB::statement('alter table crm_leads add column utm_campaign varchar(40)');
    }
};
