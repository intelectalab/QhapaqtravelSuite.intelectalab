import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { HelpTabs } from "@/features/help/HelpTabs";
import { GuideSection, ProcessGuide } from "@/features/reports/ProcessGuide";
import { DomainsAndCases, HandoffMatrix, RoleChain, StateMachines } from "@/features/reports/ProcessReference";
import { isAllowed } from "@/lib/access";
import { getAccess } from "@/lib/server/dashboard";
import { currentUser } from "@/lib/server/me";
import type { ProcessMapData } from "@/lib/reports";
import { getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Cómo trabaja tu agencia" };

export default async function FlujoPage() {
  const [data, me, access] = await Promise.all([getResource<ProcessMapData>("/reports/process-map", "No pudimos cargar la guía."), currentUser(), getAccess()]);
  const can = (href: string) => isAllowed(access?.screens ?? null, href);

  if (!data) {
    return <PageHeader title="Cómo trabaja tu agencia" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  const { conversion } = data;

  return (
    <>
      <PageHeader
        title="Cómo trabaja tu agencia"
        subtitle={data.scope === "own" ? "Tus ventas paso a paso, desde la consulta hasta el cobro." : "Una venta paso a paso, desde la consulta hasta el cobro, y quién se encarga de cada parte."}
        info={<InfoTip>Los números son los de hoy en tu agencia. En naranja se marcan los pasos a cargo de tu rol.</InfoTip>}
      />
      <HelpTabs active="/flujo" />
      <ProcessGuide data={data} role={me.role.name} can={can} />
      <p className="mb-7 text-[14px] leading-relaxed text-fg-2">
        De cada 100 consultas, <b className="text-fg">{conversion.lead_to_opportunity}</b> pasan a ser una venta posible.
        {conversion.quote_to_reservation !== null && (
          <>
            {" "}
            De cada 100 cotizaciones, <b className="text-fg">{conversion.quote_to_reservation}</b> terminan en reserva.
          </>
        )}
        {conversion.opportunity_win !== null && (
          <>
            {" "}
            De las ventas que ya se definieron, ganaste el <b className="text-fg">{conversion.opportunity_win} %</b>.
          </>
        )}
      </p>
      <h2 className="mb-3 text-[16px] font-semibold text-title">Para consultar con más detalle</h2>
      <GuideSection title="Todas las etapas y las de tu rol" about="El recorrido completo, con acceso directo a cada pantalla.">
        <RoleChain role={me.role.name} roleName={me.role.display_name ?? me.role.name} can={can} />
      </GuideSection>
      <GuideSection title="Qué significa cada estado" about="Por ejemplo, la diferencia entre «Enviada», «Vista» y «Negociación» en una cotización.">
        <StateMachines />
      </GuideSection>
      <GuideSection title="Qué le entrega cada área a la siguiente" about="Quién pasa la información, quién la recibe y qué contiene.">
        <HandoffMatrix />
      </GuideSection>
      <GuideSection title="Áreas del sistema y recorridos de prueba" about="Referencia técnica, con los códigos de proceso.">
        <DomainsAndCases can={can} />
      </GuideSection>
    </>
  );
}
