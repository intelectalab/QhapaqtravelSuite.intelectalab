import { CalendarCheck, CircleCheck, CircleDashed, Receipt, ReceiptText, Wallet } from "lucide-react";
import { Badge, StatusBadge } from "@/components/ui/Badge";
import { ProgressBar } from "@/components/ui/MiniTable";
import { SimpleTable } from "@/components/ui/SimpleTable";
import type { Figure } from "./AttentionList";
import type { HomeBlock } from "./HomeBoard";
import type { AccountingData } from "@/lib/dashboard";
import { formatMoney } from "@/lib/format";
import { PanelCard, PanelLink, RowList, shortDate, type CanOpen } from "./DashboardBlocks";
import { money } from "./panelFormat";

const DOC_TYPES: Record<string, string> = { "01": "Factura", "03": "Boleta", "07": "Nota de crédito", "08": "Nota de débito" };

export function accountingFigures({ kpis, month }: AccountingData): Figure[] {
  return [
    { label: `Comprobantes de ${month}`, value: kpis.invoices.count, note: `${money(kpis.invoices.amount)} emitido`, href: "/finanzas/facturacion", info: <p>Comprobantes electrónicos con fecha de emisión en el mes, sin borradores ni anulados. El monto suma facturas y boletas en soles.</p> },
    { label: "Observados o rechazados", value: kpis.observed.count, note: kpis.observed.count > 0 ? "Requieren corrección" : "Sin observaciones", href: "/finanzas/facturacion", info: <p>Comprobantes que el OSE o SUNAT observó o rechazó, de cualquier periodo.</p> },
    { label: "Cobros sin comprobante", value: kpis.undocumented.count, note: kpis.undocumented.count > 0 ? money(kpis.undocumented.amount) : "Todo documentado", href: "/finanzas/facturacion", info: <p>Pagos confirmados o aplicados cuya reserva no tiene un comprobante (que no sea nota de crédito) por el mismo importe, con tolerancia de S/ 0,50.</p> },
    { label: "Cuentas por cobrar abiertas", value: kpis.receivables.count, note: money(kpis.receivables.amount), href: "/finanzas/cobros", info: <p>Cuentas por cobrar que no están pagadas ni canceladas, con su saldo en soles.</p> },
  ];
}

export function accountingBlocks(data: AccountingData, can: CanOpen): HomeBlock[] {
  const { close } = data;
  const progress = close.total > 0 ? (close.done / close.total) * 100 : 0;
  return [
{ id: "undocumented", title: "Cobros sin comprobante", about: "Pagos que todavía necesitan boleta o factura.", node: (
<PanelCard icon={Receipt} title="Cobros sin comprobante" aside={<PanelLink href="/finanzas/facturacion" can={can}>Emitir</PanelLink>}>
          <RowList
            empty="Todos los cobros aplicados tienen comprobante."
            items={data.undocumented.map((row) => ({ key: row.code, icon: Receipt, tone: "sun", title: `${row.code} · ${row.method}`, detail: [row.reservation, row.date ? shortDate(row.date) : null].filter(Boolean).join(" · "), aside: <b className="font-mono">{formatMoney(row.amount, row.currency)}</b> }))}
          />
        </PanelCard>
) },
{ id: "close", title: "Cierre del mes", about: "Controles hechos y por hacer.", node: (
<PanelCard icon={CalendarCheck} title={`Cierre de ${close.label.toLowerCase()}`} aside={<PanelLink href="/finanzas/cierre" can={can}>Cierre</PanelLink>}>
          <div className="mb-2 flex items-center justify-between text-[13px]">
            <span className="text-fg-2">
              {close.done} de {close.total} controles
            </span>
            <Badge tone={close.status === "cerrado" ? "ok" : "warn"}>{close.status === "cerrado" ? "Periodo cerrado" : "Abierto"}</Badge>
          </div>
          <ProgressBar value={progress} tone={close.done === close.total ? "ok" : "warn"} />
          <ul className="mt-3">
            {close.checks.map((check) => (
              <li key={check.label} className="flex items-center gap-2.5 border-t border-line-2 py-2 text-[13px] first:border-t-0">
                {check.ok ? <CircleCheck size={16} className="flex-none text-ok" /> : <CircleDashed size={16} className={check.manual ? "flex-none text-fg-3" : "flex-none text-bad"} />}
                <span className="min-w-0 flex-1">{check.label}</span>
                <span className="text-[12px] text-fg-3">{check.manual ? "Manual" : "Automático"}</span>
              </li>
            ))}
          </ul>
        </PanelCard>
) },
{ id: "invoices", title: "Comprobantes emitidos", about: "Los últimos, con su estado.", wide: true, node: (
<PanelCard icon={ReceiptText} title="Comprobantes emitidos" aside={<PanelLink href="/finanzas/facturacion" can={can}>Facturación</PanelLink>}>
          <SimpleTable
            empty="Aún no se emitieron comprobantes."
            columns={[{ header: "Comprobante" }, { header: "Tipo" }, { header: "Cliente" }, { header: "Fecha" }, { header: "Importe", align: "right" }, { header: "Estado" }]}
            rows={data.invoices.map((row) => ({
              key: row.number,
              cells: [
                <span key="number" className="font-mono text-[12.5px]">
                  {row.number}
                </span>,
                DOC_TYPES[row.type] ?? row.type,
                row.client,
                shortDate(row.date),
                `${row.credit ? "−" : ""}${formatMoney(row.total, row.currency)}`,
                <StatusBadge key="status" status={row.status} />,
              ],
            }))}
          />
        </PanelCard>
) },
{ id: "receivables", title: "Cuentas por cobrar", about: "Saldos abiertos y vencidos.", wide: true, node: (
<PanelCard icon={Wallet} title="Cuentas por cobrar" aside={<PanelLink href="/finanzas/cobros" can={can}>Cobros</PanelLink>}>
          <RowList
            empty="No hay cuentas por cobrar abiertas."
            items={data.receivables.map((row) => ({
              key: row.code,
              icon: Wallet,
              tone: row.overdue ? "bad" : "violet",
              title: `${row.code} · ${row.client}`,
              detail: `${row.concept ?? "Cuota"} · ${row.overdue ? "venció" : "vence"} ${shortDate(row.due)}`,
              aside: (
                <>
                  <b className="font-mono">{formatMoney(row.balance, row.currency)}</b>
                  <StatusBadge status={row.status} />
                </>
              ),
            }))}
          />
        </PanelCard>
) },
  ];
}
