import { ConsultModeNotice } from "@/components/ui/ConsultMode";
import { ChartPie, Megaphone, Timer, UserRoundCheck } from "lucide-react";
import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { Card } from "@/components/ui/Card";
import { ChartsPanel } from "@/components/ui/ChartsPanel";
import { InfoTip } from "@/components/ui/InfoTip";
import { TintCardTitle } from "@/components/ui/Tinted";
import { LeadsTable } from "@/features/leads/LeadsTable";
import { LeadCreateAction } from "@/features/leads/LeadCreateAction";
import { LeadJourney } from "@/features/leads/LeadJourney";
import { LeadSettingsAction } from "@/features/leads/LeadSettingsAction";
import { formatPercent } from "@/lib/format";
import { leadConversion } from "@/lib/reports";
import { ReportChartView } from "@/features/reports/ReportCharts";
import { leadStatusLabel, formatMinutes, type LeadRow, type ResponseFigure } from "@/lib/leads";
import { getAdvisors, getCatalogs, getLeadSettings, getResponseTimes, listLeads } from "@/lib/server/leads";
import { getSavedViews } from "@/lib/server/savedViews";

export const metadata: Metadata = { title: "Consultas" };

const tally = (leads: LeadRow[], key: (lead: LeadRow) => string) =>
  [...leads.reduce((counts, lead) => counts.set(key(lead), (counts.get(key(lead)) ?? 0) + 1), new Map<string, number>())].sort((a, b) => b[1] - a[1]).map(([label, value]) => ({ label, value }));

const medianSeries = (rows: ({ label?: string; name?: string } & ResponseFigure)[]) =>
  rows.filter((row) => row.median_minutes !== null).map((row) => ({ label: row.label ?? row.name ?? "", value: row.median_minutes ?? 0 }));

export default async function LeadsPage({ searchParams }: PageProps<"/crm/leads">) {
  const [leads, catalogs, advisors, settings, times, savedViews, { nuevo }] = await Promise.all([listLeads(), getCatalogs(), getAdvisors(), getLeadSettings(), getResponseTimes(), getSavedViews("leads"), searchParams]);
  const conversion = leadConversion(leads.map((lead) => lead.status));

  return (
    <>
      <PageHeader
        title="Consultas"
        subtitle={`${leads.length} consultas · ${formatPercent(conversion.rate ?? 0)} convertidas en cliente y oportunidad`}
        actions={
          catalogs ? (
            <div className="flex flex-wrap items-center justify-end gap-2">
              {settings && <LeadSettingsAction settings={settings} />}
              <LeadCreateAction catalogs={catalogs} advisors={advisors} defaultOpen={nuevo === "1"} requireClassification={settings?.values.capture_mode === "completo"} />
            </div>
          ) : undefined
        }
        info={
          <>
            <InfoTip>Cada consulta se compara con las consultas y clientes que ya existen, se asigna, se contacta y se califica antes de convertirla en cliente y oportunidad. Los duplicados no cuentan para la conversión.</InfoTip>
            <ChartsPanel title="Gráficos de consultas" description="Todas las consultas de la lista, por fuente y por estado, y cuánto tardan en recibir el primer contacto.">
              <section className="grid gap-4 lg:grid-cols-2">
                <Card className="lift">
                  <TintCardTitle icon={Megaphone} title="Consultas por fuente" aside={<InfoTip label="De dónde sale">Todas las consultas que ves en la lista, agrupadas por la fuente con la que se registraron.</InfoTip>} />
                  <ReportChartView tone="t1" chart={{ key: "source", title: "Consultas por fuente", type: "hbar", format: "number", series: tally(leads, (lead) => lead.source) }} />
                </Card>
                <Card className="lift">
                  <TintCardTitle icon={ChartPie} title="Consultas por estado" aside={<InfoTip label="De dónde sale">Las mismas consultas, según el estado en que están hoy. Pasa el cursor por la dona para ver el detalle.</InfoTip>} />
                  <ReportChartView tone="t4" chart={{ key: "status", title: "Consultas por estado", type: "donut", format: "number", series: tally(leads, (lead) => leadStatusLabel(lead.status)) }} />
                </Card>
                {times && (
                  <>
                    <Card className="lift">
                      <TintCardTitle
                        icon={UserRoundCheck}
                        title={`Primera respuesta por asesor · ${formatMinutes(times.response.median_minutes)}`}
                        aside={<InfoTip label="De dónde sale">Mediana de minutos entre la asignación y el primer contacto registrado, en las consultas de los últimos {times.days} días. La mediana no se deja arrastrar por un caso aislado. Despachar tomó {formatMinutes(times.dispatch.median_minutes)} en la mediana.</InfoTip>}
                      />
                      <ReportChartView tone="t2" chart={{ key: "response-advisor", title: "Minutos hasta el primer contacto, por asesor", type: "hbar", format: "number", series: medianSeries(times.by_advisor) }} />
                    </Card>
                    <Card className="lift">
                      <TintCardTitle icon={Timer} title="Primera respuesta por canal" aside={<InfoTip label="De dónde sale">La misma mediana, separada por el canal por el que llegó la consulta. Sirve para afinar los plazos por canal en Ajustes.</InfoTip>} />
                      <ReportChartView tone="t3" chart={{ key: "response-channel", title: "Minutos hasta el primer contacto, por canal", type: "hbar", format: "number", series: medianSeries(times.by_channel) }} />
                    </Card>
                  </>
                )}
              </section>
            </ChartsPanel>
          </>
        }
      />
      <ConsultModeNotice permissions={["crm.leads.manage"]} what="registrar ni gestionar consultas" />
      <LeadJourney leads={leads} />
      <LeadsTable leads={leads} catalogs={catalogs} savedViews={savedViews} />
    </>
  );
}
