import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { TabbedCard } from "@/components/ui/RouteTabs";
import { DifferencesTable, ImportOtaSettlementAction, SettlementsTable } from "@/features/finance/OtaSettlements";
import type { OtaSettlement, OtaSettlementLine, OtaSettlementOverview } from "@/lib/ota-settlements";
import { getCollection, getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Liquidaciones de OTAs" };

const BASE = "/finanzas/liquidaciones-ota";

export default async function LiquidacionesOtaPage({ searchParams }: { searchParams: Promise<{ tab?: string }> }) {
  const [overview, params] = await Promise.all([getResource<OtaSettlementOverview>("/finance/ota-settlements/overview", "No pudimos cargar las liquidaciones."), searchParams]);

  if (!overview) {
    return <PageHeader title="Liquidaciones de OTAs" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  const tab = params.tab === "liquidaciones" ? "liquidaciones" : "diferencias";
  const [differences, settlements] = await Promise.all([
    tab === "diferencias" ? getCollection<OtaSettlementLine, unknown>("/finance/ota-settlements/differences?page[size]=200", "No pudimos cargar las diferencias.") : null,
    tab === "liquidaciones" ? getCollection<OtaSettlement, unknown>("/finance/ota-settlements?page[size]=200", "No pudimos cargar las liquidaciones.") : null,
  ]);
  const tabs = [
    { href: BASE, label: "Diferencias por resolver", count: overview.kpis.open },
    { href: `${BASE}?tab=liquidaciones`, label: "Liquidaciones", count: overview.kpis.settlements },
  ];

  return (
    <>
      <PageHeader
        title="Liquidaciones de OTAs"
        subtitle="Lo que cada OTA te pagó, cruzado con las reservas del canal."
        info={<InfoTip>Cada línea del archivo se cruza con su reserva por la referencia de la OTA y se compara el neto esperado (venta menos comisión) con lo pagado, con la tolerancia de cada conexión. También aparecen las reservas confirmadas del periodo que la OTA no pagó.</InfoTip>}
        actions={overview.connections.length > 0 ? <ImportOtaSettlementAction overview={overview} /> : undefined}
      />
      <TabbedCard tabs={tabs} active={tab === "diferencias" ? BASE : `${BASE}?tab=liquidaciones`}>
        {tab === "diferencias" ? <DifferencesTable rows={differences?.items ?? []} overview={overview} /> : <SettlementsTable rows={settlements?.items ?? []} overview={overview} />}
      </TabbedCard>
    </>
  );
}
