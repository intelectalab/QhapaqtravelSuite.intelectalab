import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { AssistantPacksCard } from "@/features/platform/AssistantPacks";
import { ConsoleReadOnly, ReadOnlyNotice } from "@/features/platform/ConsoleReadOnly";
import { PlansSection } from "@/features/platform/PlansSection";
import { PlansTable } from "@/features/platform/PlansTable";
import type { AssistantRequestPack } from "@/lib/platform";
import { getPlanRules } from "@/lib/server/platformConsole";
import { consoleCanManage, listPlans, platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Planes" };

export default async function PlanesPage() {
  const [plans, rules, packs, manage] = await Promise.all([listPlans(), getPlanRules(), platformGet<AssistantRequestPack[]>("/ai/request-packs"), consoleCanManage()]);

  return (
    <>
      <PageHeader
        title="Planes"
        subtitle="Lo que puede contratar cada agencia: precio, módulos y límites."
        info={<InfoTip>Los límites marcados con el símbolo de infinito no tienen tope. Los precios no incluyen IGV.</InfoTip>}
      />
      <ConsoleReadOnly readOnly={!manage}>
        {!manage && <ReadOnlyNotice>Ves los planes en modo consulta. Los cambios los hace un Super Admin.</ReadOnlyNotice>}
        <PlansSection plans={plans.length} rules={rules.rules} manage={manage}>
          <PlansTable plans={plans} />
        </PlansSection>
        <AssistantPacksCard packs={packs} />
      </ConsoleReadOnly>
    </>
  );
}
