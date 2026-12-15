import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { SettlementActions, SettlementLinesTable } from "@/features/finance/OtaSettlements";
import { formatDate, formatMoney } from "@/lib/format";
import type { OtaSettlement, OtaSettlementLine, OtaSettlementOverview } from "@/lib/ota-settlements";
import { getCollection, getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Liquidación de OTA" };

export default async function LiquidacionOtaPage({ params }: { params: Promise<{ code: string }> }) {
  const { code } = await params;
  const path = `/finance/ota-settlements/${encodeURIComponent(code)}`;
  const [settlement, overview, lines] = await Promise.all([
    getResource<OtaSettlement>(path, "No pudimos cargar la liquidación."),
    getResource<OtaSettlementOverview>("/finance/ota-settlements/overview", "No pudimos cargar las liquidaciones."),
    getCollection<OtaSettlementLine, unknown>(`${path}/lines?page[size]=500`, "No pudimos cargar las líneas."),
  ]);

  if (!settlement || !overview) {
    return <PageHeader title="Liquidación de OTA" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  const gap = settlement.total_gap !== null && Number(settlement.total_gap) !== 0 ? ` · el total declarado difiere en ${formatMoney(settlement.total_gap, settlement.currency)}` : "";

  return (
    <>
      <PageHeader
        title={`${settlement.code} · ${settlement.connection.name}`}
        subtitle={`Viajes del ${formatDate(settlement.period_from)} al ${formatDate(settlement.period_to)} · ${formatMoney(settlement.lines_total, settlement.currency)} en ${settlement.lines_count} líneas${gap}`}
        info={<InfoTip>{settlement.filename ? `Archivo ${settlement.filename}. ` : ""}{settlement.payout_ref ? `Pago ${settlement.payout_ref}${settlement.payout_date ? ` del ${formatDate(settlement.payout_date)}` : ""}. ` : ""}La tolerancia de la conexión decide qué diferencia de redondeo se acepta.</InfoTip>}
        actions={<SettlementActions settlement={settlement} />}
      />
      <section className="rounded-card border border-line bg-surface p-5 shadow-card">
        <SettlementLinesTable rows={lines?.items ?? []} overview={overview} />
      </section>
    </>
  );
}
