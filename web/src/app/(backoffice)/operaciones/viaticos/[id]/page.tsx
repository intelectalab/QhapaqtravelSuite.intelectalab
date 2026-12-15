import { HandCoins, History, ReceiptText, TriangleAlert } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { cache } from "react";
import { PageHeader } from "@/components/shell/PageHeader";
import { Card } from "@/components/ui/Card";
import { TintCardTitle, TintTile } from "@/components/ui/Tinted";
import { AdvanceExpenseAction, AdvanceStatus, EditAdvanceAction, ExpenseList, MovementList, SettleAdvanceAction, VoidAdvanceAction } from "@/features/operations/CashAdvances";
import type { CashAdvanceDetail, CashAdvanceOptions } from "@/lib/cash-advances";
import { formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { getResource } from "@/lib/server/resource";

const getAdvance = cache(async (id: string) => (await getResource<CashAdvanceDetail>(`/ops/cash-advances/${encodeURIComponent(id)}`, "No pudimos cargar el viático.")) ?? notFound());

export async function generateMetadata({ params }: PageProps<"/operaciones/viaticos/[id]">): Promise<Metadata> {
  const { id } = await params;
  const advance = await getAdvance(id);
  return { title: `${advance.code} · ${advance.guide}` };
}

export default async function ViaticoPage({ params }: PageProps<"/operaciones/viaticos/[id]">) {
  const { id } = await params;
  const advance = await getAdvance(id);
  const options = advance.open && advance.can.expenses ? await getResource<CashAdvanceOptions>("/ops/cash-advances/options", "No pudimos cargar las opciones del viático.") : null;
  const targetHref = advance.target.kind === "orden" ? `/operaciones/ordenes/${advance.target.code}` : `/operaciones/salidas-compartidas/${advance.target.code}`;
  const pending = Math.round((advance.amount - advance.spent) * 100) / 100;

  return (
    <>
      <PageHeader
        back={{ href: "/operaciones/viaticos", label: "Viáticos de guías" }}
        jump={false}
        title={advance.guide}
        info={<span className="ml-2"><AdvanceStatus row={advance} /></span>}
        subtitle={
          <span>
            {advance.code} · {advance.purpose} ·{" "}
            <Link href={targetHref} className="hover:text-accent hover:underline">
              {advance.target.code} {advance.target.label}
            </Link>
          </span>
        }
        actions={
          <div className="flex flex-wrap items-center justify-end gap-2">
            {advance.open && advance.can.expenses && <EditAdvanceAction advance={advance} />}
            {advance.open && advance.can.deliver && advance.expenses.length === 0 && <VoidAdvanceAction advance={advance} />}
            {advance.open && advance.can.deliver && options && <SettleAdvanceAction advance={advance} options={options} />}
          </div>
        }
      />

      <section className="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <TintTile icon={HandCoins} label="Entregado" value={formatMoney(advance.amount, advance.currency)} note={`${advance.account.name} · ${formatDate(advance.date)}`} info={<p>Efectivo que salió de la caja o cuenta al entregar el viático. Es el egreso de Tesorería.</p>} />
        <TintTile icon={ReceiptText} label="Gastado" value={formatMoney(advance.spent, advance.currency)} note={`${advance.expenses.length} ${advance.expenses.length === 1 ? "gasto" : "gastos"}`} info={<p>Suma de los gastos registrados con su categoría y comprobante. Va al costo de la reserva en Rentabilidad si el ajuste está encendido.</p>} />
        <TintTile icon={History} label={pending < 0 ? "A reembolsar" : advance.open ? "Por rendir" : "Vuelto"} value={formatMoney(Math.abs(advance.open ? pending : advance.returned || advance.reimbursed), advance.currency)} note={advance.settled_at ? `Cerrado ${formatDateTime(advance.settled_at, false)}` : "Lo entregado menos lo gastado"} info={<p>Mientras está abierto, lo que el guía todavía tiene en mano. Al cerrar, el vuelto que devolvió o el reembolso que se le pagó.</p>} />
        <TintTile icon={TriangleAlert} label="Previsto" value={advance.expected_amount !== null ? formatMoney(advance.expected_amount, advance.currency) : "—"} note={advance.warnings_ack ? `${advance.warnings_ack.warnings.length} avisos aceptados al entregar` : "Sin avisos al entregar"} info={<p>Costo en efectivo que se esperaba al entregar. Si la entrega tuvo avisos (vacaciones, tope, viáticos sin rendir), aquí quedan los que se aceptaron.</p>} />
      </section>

      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
        <Card>
          <TintCardTitle icon={ReceiptText} title="Gastos" aside={advance.open && options ? <AdvanceExpenseAction advance={advance} options={options} /> : undefined} />
          <ExpenseList advance={advance} />
        </Card>
        <div className="flex flex-col gap-5">
          <Card>
            <TintCardTitle icon={HandCoins} title="Movimientos de caja" />
            <MovementList advance={advance} />
          </Card>
          {(advance.note || advance.warnings_ack || advance.void_reason) && (
            <Card>
              <TintCardTitle icon={TriangleAlert} title="Notas" />
              <div className="grid gap-2 text-[13px] text-fg-2">
                {advance.note && <p>{advance.note}</p>}
                {advance.warnings_ack?.warnings.map((note) => <p key={note} className="text-warn">{note}</p>)}
                {advance.void_reason && <p className="text-bad">Anulado: {advance.void_reason}</p>}
              </div>
            </Card>
          )}
        </div>
      </div>
    </>
  );
}
