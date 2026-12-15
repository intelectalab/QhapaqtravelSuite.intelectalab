<?php

declare(strict_types=1);

use App\Domain\Help\Support\HelpAssistantDesk;
use App\Domain\Platform\Support\BookingRuleCatalog;
use App\Domain\Platform\Support\PlanCatalog;
use App\Domain\Platform\Support\PlanFeatureRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table fin_ai_credit_ledger drop constraint if exists fin_ai_credit_ledger_kind_check;
            alter table fin_ai_credit_ledger add constraint fin_ai_credit_ledger_kind_check check (kind in ('contenido', 'imagenes', 'ayuda'));
            alter table fin_ai_credit_ledger drop constraint if exists ck_fin_ai_credit_ledger_2;
            alter table fin_ai_credit_ledger add constraint ck_fin_ai_credit_ledger_2 check (movement <> 'consumo' or (credits < 0 and (job_id is not null or kind = 'ayuda')));
            alter table platform_ai_credit_packs drop constraint if exists platform_ai_credit_packs_kind_check;
            alter table platform_ai_credit_packs add constraint platform_ai_credit_packs_kind_check check (kind in ('contenido', 'imagenes', 'ayuda'));
            alter table plan_limits drop constraint if exists plan_limits_metric_check;
            alter table plan_limits add constraint plan_limits_metric_check check (metric in ('users', 'sedes', 'storage_gb', 'reservations_month', 'whatsapp_month', 'email_month', 'api_calls_month', 'api_rate_per_min', 'webhooks', 'api_keys', 'ai_requests', 'ai_help_month'));
            comment on column plan_limits.metric is '[Fase 4 IA] Suma ai_help_month: preguntas al asistente de ayuda al mes (créditos de tipo ayuda). Vacío = sin límite.';
            comment on column fin_ai_credit_ledger.kind is '[Fase 4 IA] contenido e imagenes (Contenido con IA) o ayuda (asistente de ayuda, con su propia asignación mensual por plan). Un consumo de ayuda no tiene trabajo asociado.';
            SQL);

        foreach (DB::table('plans')->get(['id', 'name']) as $plan) {
            if (! DB::table('plan_limits')->where('plan_id', $plan->id)->where('metric', HelpAssistantDesk::METRIC)->exists()) {
                DB::table('plan_limits')->insert(['plan_id' => $plan->id, 'metric' => HelpAssistantDesk::METRIC, 'value' => PlanCatalog::AI_HELP[$plan->name] ?? null, 'hard' => true]);
            }
        }

        $rule = PlanFeatureRules::RULES[HelpAssistantDesk::RULE];
        $catalog = app(BookingRuleCatalog::class);
        $catalog->addMissing([BookingRuleCatalog::definition(HelpAssistantDesk::RULE, PlanFeatureRules::GROUP, $rule['name'], $rule['description'], $rule['min_plan'], $rule['scope'], $rule['default_enabled'], $rule['params'])]);
        $catalog->fillTenants();
    }

    public function down(): void
    {
        DB::table('sys_booking_rules')->where('code', HelpAssistantDesk::RULE)->delete();
        DB::table('plan_rule_entitlements')->where('rule_code', HelpAssistantDesk::RULE)->delete();
        DB::table('sys_booking_rule_catalog')->where('code', HelpAssistantDesk::RULE)->delete();
        DB::table('plan_limits')->where('metric', HelpAssistantDesk::METRIC)->delete();
        DB::table('fin_ai_credit_ledger')->where('kind', 'ayuda')->delete();
        DB::unprepared(<<<'SQL'
            alter table fin_ai_credit_ledger drop constraint if exists fin_ai_credit_ledger_kind_check;
            alter table fin_ai_credit_ledger add constraint fin_ai_credit_ledger_kind_check check (kind in ('contenido', 'imagenes'));
            alter table fin_ai_credit_ledger drop constraint if exists ck_fin_ai_credit_ledger_2;
            alter table fin_ai_credit_ledger add constraint ck_fin_ai_credit_ledger_2 check (movement <> 'consumo' or (job_id is not null and credits < 0));
            alter table platform_ai_credit_packs drop constraint if exists platform_ai_credit_packs_kind_check;
            alter table platform_ai_credit_packs add constraint platform_ai_credit_packs_kind_check check (kind in ('contenido', 'imagenes'));
            alter table plan_limits drop constraint if exists plan_limits_metric_check;
            alter table plan_limits add constraint plan_limits_metric_check check (metric in ('users', 'sedes', 'storage_gb', 'reservations_month', 'whatsapp_month', 'email_month', 'api_calls_month', 'api_rate_per_min', 'webhooks', 'api_keys', 'ai_requests'));
            SQL);
    }
};
