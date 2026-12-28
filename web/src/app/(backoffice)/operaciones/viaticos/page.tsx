import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { AdvanceInfo, CashAdvancesTable, DeliverAdvanceAction } from "@/features/operations/CashAdvances";
import type { CashAdvanceList, CashAdvanceOptions } from "@/lib/cash-advances";
import { getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Viáticos de guías" };

export default async function ViaticosPage({ searchParams }: PageProps<"/operaciones/viaticos">) {
  const { q } = await searchParams;
  const data = await getResource<CashAdvanceList>("/ops/cash-advances", "No pudimos cargar los viáticos.");
  if (!data) return <PageHeader title="Viáticos de guías" subtitle="Tu rol no tiene acceso a esta sección." />;
  const options = data.can.deliver ? await getResource<CashAdvanceOptions>("/ops/cash-advances/options", "No pudimos cargar las opciones del viático.") : null;
  const today = new Date().toISOString().slice(0, 10);

  return (
    <>
      <PageHeader title="Viáticos de guías" subtitle="Efectivo entregado por salida, lo que se gastó y lo que falta rendir." info={<AdvanceInfo />} actions={options ? <DeliverAdvanceAction options={options} /> : undefined} />
      <CashAdvancesTable data={data} today={today} initialSearch={typeof q === "string" ? q : undefined} />
    </>
  );
}
