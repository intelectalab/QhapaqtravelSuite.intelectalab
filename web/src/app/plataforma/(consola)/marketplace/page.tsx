import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { ConsoleSettlementsTable, type ConsoleMarketplaceOverview, MarketplacePolicyNote, MarketplaceSettingsAction } from "@/features/platform/ConsoleMarketplace";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Mercado entre agencias" };

export default async function PlatformMarketplacePage() {
  const overview = await platformGet<ConsoleMarketplaceOverview>("/marketplace/settlements");

  return (
    <>
      <PageHeader
        title="Mercado entre agencias"
        subtitle="Liquidaciones de las ventas entre agencias y la tarifa de plataforma que paga quien vende."
        info={<InfoTip>Las agencias entran a este mercado desde su Configuración › Canales (plan Enterprise). La consola no ve clientes ni reservas: solo el resumen de cada liquidación, que se arma con las tablas de plataforma del mercado entre agencias.</InfoTip>}
        actions={<MarketplaceSettingsAction policy={overview.policy} />}
      />
      <ConsoleSettlementsTable overview={overview} />
      <MarketplacePolicyNote policy={overview.policy} />
    </>
  );
}
