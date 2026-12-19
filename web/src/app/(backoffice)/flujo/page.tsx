import { Percent, Route, Target, Trophy } from "lucide-react";
import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { TintCardTitle, TintTile } from "@/components/ui/Tinted";
import { ProcessFlow } from "@/features/reports/ProcessFlow";
import { DomainsAndCases, HandoffMatrix, RoleChain, StateMachines } from "@/features/reports/ProcessReference";
import { isAllowed } from "@/lib/access";
import { getAccess } from "@/lib/server/dashboard";
import { currentUser } from "@/lib/server/me";
import type { ProcessMapData } from "@/lib/reports";
import { getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Mapa de procesos" };

export default async function FlujoPage() {
  const [data, me, access] = await Promise.all([getResource<ProcessMapData>("/reports/process-map", "No pudimos cargar el mapa de procesos."), currentUser(), getAccess()]);
  const can = (href: string) => isAllowed(access?.screens ?? null, href);

  if (!data) {
    return <PageHeader title="Mapa de procesos" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  const { conversion } = data;

  return (
    <>
      <PageHeader
        title="Mapa de procesos"
        subtitle={data.scope === "own" ? "El recorrido de tus ventas, de la primera consulta al cobro." : "El recorrido completo de una venta, de la primera consulta al cobro."}
        info={<InfoTip>Cada etapa muestra lo que hoy está en curso. Entre etapas verás la tasa de paso calculada con los registros reales.</InfoTip>}
      />
      <section className="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <TintTile icon={Percent} label="Leads que pasan a oportunidad" value={`${conversion.lead_to_opportunity} %`} info={<p>Leads en estado convertido sobre el total de leads de la agencia.</p>} />
        <TintTile icon={Trophy} label="Oportunidades ganadas" value={conversion.opportunity_win !== null ? `${conversion.opportunity_win} %` : "Sin cierres"} note="Sobre las cerradas" info={<p>Oportunidades ganadas sobre las cerradas (ganadas más perdidas). Las abiertas no cuentan.</p>} />
        <TintTile icon={Target} label="Cotizaciones convertidas en reserva" value={conversion.quote_to_reservation !== null ? `${conversion.quote_to_reservation} %` : "Sin datos"} info={<p>Cotizaciones convertidas en reserva sobre el total de cotizaciones registradas.</p>} />
      </section>
      <Card className="mb-5">
        <TintCardTitle icon={Route} title="Lead → oportunidad → cotización → reserva → operación → cobro" />
        <ProcessFlow data={data} />
      </Card>
      <RoleChain role={me.role.name} roleName={me.role.display_name ?? me.role.name} can={can} />
      {me.role.name === "tenant_admin" && (
        <details className="mb-5 rounded-tile border border-line bg-surface">
          <summary className="cursor-pointer px-4 py-3 text-[13.5px] font-semibold">Referencia técnica de procesos</summary>
          <div className="border-t border-line px-4 pb-4 pt-4">
            <section className="mb-5 grid items-start gap-5 xl:grid-cols-2">
              <StateMachines />
              <DomainsAndCases can={can} />
            </section>
            <HandoffMatrix />
          </div>
        </details>
      )}
    </>
  );
}
