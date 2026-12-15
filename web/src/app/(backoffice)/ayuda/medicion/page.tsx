import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { ViewSwitch } from "@/components/ui/ViewSwitch";
import { HelpInsightsBoard } from "@/features/help/HelpInsightsBoard";
import { AGENCY_HELP, type HelpInsights } from "@/lib/help";
import { getResource } from "@/lib/server/resource";
import { resolveHelpSearch } from "./actions";

export const metadata: Metadata = { title: "Medición de la ayuda" };

const one = (value: string | string[] | undefined) => (Array.isArray(value) ? value[0] : value) ?? "";

const PERIOD_LABELS: Record<number, string> = { 7: "7 días", 30: "30 días", 90: "90 días" };

function insightsQuery(days: string, role: string): string {
  const params = new URLSearchParams();
  if (days) params.set("days", days);
  if (role) params.set("role", role);
  const query = params.toString();
  return query ? `?${query}` : "";
}

export default async function MedicionAyudaPage({ searchParams }: PageProps<"/ayuda/medicion">) {
  const params = await searchParams;
  const days = one(params.days);
  const role = one(params.role);
  const insights = await getResource<HelpInsights>(`/help/insights${insightsQuery(days, role)}`, "No pudimos cargar la medición de la ayuda.");
  const back = { href: AGENCY_HELP.centerHref, label: "Centro de ayuda" };

  if (!insights) {
    return <PageHeader title="Medición de la ayuda" subtitle="Solo quien administra la ayuda de la agencia ve esta medición." back={back} />;
  }

  const link = (next: { days?: number; role?: string | null }) => {
    return `/ayuda/medicion${insightsQuery(String(next.days ?? insights.period.days), (next.role === undefined ? insights.role : next.role) ?? "")}`;
  };

  return (
    <>
      <PageHeader
        back={back}
        title="Medición de la ayuda"
        subtitle="Qué busca tu equipo sin encontrarlo, en qué pantallas pide ayuda y qué artículos no responden lo que prometen."
        info={<InfoTip>Se cuenta por rol y por día, nunca por persona: sirve para mejorar los artículos y las pantallas, no para vigilar a quien pide ayuda.</InfoTip>}
        actions={<ViewSwitch label="Periodo" modes={insights.period.options.map((option) => ({ href: link({ days: option }), label: PERIOD_LABELS[option] ?? `${option} días`, active: option === insights.period.days }))} />}
      />
      {insights.roles.length > 1 && <ViewSwitch label="Rol" className="mb-4 flex-wrap" modes={[{ href: link({ role: null }), label: "Todos los roles", active: insights.role === null }, ...insights.roles.map((option) => ({ href: link({ role: option.value }), label: option.label, active: insights.role === option.value }))]} />}
      <HelpInsightsBoard insights={insights} resolve={resolveHelpSearch} />
    </>
  );
}
