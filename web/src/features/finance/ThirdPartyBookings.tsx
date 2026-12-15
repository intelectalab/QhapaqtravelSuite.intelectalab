"use client";

import { CircleCheck, CircleDashed, Link2Off, RefreshCw, Scale } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useTransition } from "react";
import { DataTable } from "@/components/table/DataTable";
import type { Column, FilterConfig, MetricFilter } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { InfoTip } from "@/components/ui/InfoTip";
import { useQuickAction } from "@/components/ui/QuickAction";
import { toast } from "@/components/ui/Toast";
import { acceptProviderAmount, reconcileThirdParty } from "@/app/(backoffice)/finanzas/proveedores/terceros-actions";
import { formatDate, formatMoney } from "@/lib/format";
import { RECONCILIATION_TONES, type ThirdPartyBookingRow, type ThirdPartyBookingsOverview } from "@/lib/third-party";

const money = (amount: string | null, currency: string | null) => (amount === null || currency === null ? "—" : formatMoney(amount, currency));

function ReconcileButton({ disabled }: { disabled: boolean }) {
  const router = useRouter();
  const [pending, start] = useTransition();
  const run = () =>
    start(async () => {
      const result = await reconcileThirdParty();
      toast(result.message, result.ok ? "ok" : "bad");
      if (result.ok) router.refresh();
    });
  return (
    <Button size="sm" variant="primary" icon={<RefreshCw size={15} />} onClick={run} disabled={disabled || pending} data-testid="third-party-reconcile">
      {pending ? "Consultando al proveedor…" : "Conciliar ahora"}
    </Button>
  );
}

function AcceptButton({ row }: { row: ThirdPartyBookingRow }) {
  const { run, pending } = useQuickAction(acceptProviderAmount, { message: null, done: false });
  return (
    <Button size="sm" icon={<Scale size={15} />} onClick={() => run({ id: row.id }, `Aceptamos ${money(row.provider_confirmed_net, row.cost_currency)} del proveedor: el costo y la cuenta por pagar se actualizaron.`)} disabled={pending} data-testid="third-party-accept">
      {pending ? "Un momento…" : "Aceptar monto"}
    </Button>
  );
}

export function ThirdPartyBookings({ data }: { data: ThirdPartyBookingsOverview }) {
  const columns: Column<ThirdPartyBookingRow>[] = [
    {
      id: "booking",
      header: "Reserva con el proveedor",
      mobile: "title",
      cell: (row) => (
        <span className="min-w-0">
          <span className="font-semibold">{row.summary}</span>
          <small className="block text-xs text-fg-3">
            {row.provider}
            {row.pnr ? ` · localizador ${row.pnr}` : ""}
          </small>
        </span>
      ),
    },
    {
      id: "reservation",
      header: "Reserva",
      cell: (row) =>
        row.reservation_code ? (
          <Link href={`/reservas/${row.reservation_code}`} className="text-[13px] hover:underline">
            {row.reservation_code}
            {row.service_code && <span className="block text-xs text-fg-3">{row.service_code}</span>}
          </Link>
        ) : (
          <span className="text-[13px] text-fg-3">—</span>
        ),
    },
    {
      id: "cost",
      header: "Costo neto",
      align: "right",
      cell: (row) => (
        <span className="font-mono text-[13px]">
          {money(row.cost_amount, row.cost_currency)}
          {row.provider_confirmed_net !== null && row.reconciliation_status === "diferencia" && <small className="block text-xs text-bad">Proveedor: {money(row.provider_confirmed_net, row.cost_currency)}</small>}
        </span>
      ),
    },
    { id: "sell", header: "Venta", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px]">{formatMoney(row.sell_amount, row.sell_currency)}{row.markup_pct !== null && <small className="block text-xs text-fg-3">margen {Number(row.markup_pct)} %</small>}</span> },
    {
      id: "payable",
      header: "Cuenta por pagar",
      wideOnly: true,
      cell: (row) =>
        row.payable ? (
          <Link href={`/finanzas/proveedores/${row.payable.code}`} className="text-[13px] hover:underline">
            {row.payable.code}
            <span className="block text-xs text-fg-3">{formatMoney(row.payable.amount, row.payable.currency)}</span>
          </Link>
        ) : (
          <span className="text-[13px] text-fg-3">{row.status === "anulada" ? "Anulada" : "Sin generar"}</span>
        ),
    },
    {
      id: "reconciliation",
      header: "Conciliación",
      mobile: "detail",
      cell: (row) => (
        <span className="inline-flex flex-col items-start gap-1">
          <Badge tone={row.reconciliation_status ? RECONCILIATION_TONES[row.reconciliation_status] : "mute"}>{row.reconciliation_label ?? "Por conciliar"}</Badge>
          {row.reconciliation_note && <small className="max-w-[260px] text-xs text-fg-3">{row.reconciliation_note}</small>}
          {row.cancelled_at && <small className="text-xs text-fg-3">Anulada el {formatDate(row.cancelled_at)}{row.penalty_amount !== null && Number(row.penalty_amount) > 0 ? ` · penalidad ${money(row.penalty_amount, row.cost_currency)}` : ""}</small>}
        </span>
      ),
    },
    { id: "actions", header: "", mobile: "hidden", align: "right", cell: (row) => (row.can_accept ? <AcceptButton row={row} /> : null) },
  ];
  const count = (key: string) => data.kpis.find((kpi) => kpi.key === key)?.count ?? 0;
  const metrics: MetricFilter<ThirdPartyBookingRow>[] = [
    { id: "pending", label: "Por conciliar", icon: <CircleDashed size={19} />, display: String(count("pendiente")), info: <p>Reservas emitidas con un proveedor externo cuyo costo todavía no comparamos con lo que el proveedor confirma.</p>, matches: (row) => (row.reconciliation_status ?? "pendiente") === "pendiente" },
    { id: "diff", label: "Con diferencia", icon: <Scale size={19} />, display: String(count("diferencia")), note: "El proveedor confirma otro monto", info: <p>El costo confirmado por el proveedor no coincide con el costo del servicio o con la cuenta por pagar. Acepta el monto del proveedor si es correcto.</p>, matches: (row) => row.reconciliation_status === "diferencia" },
    { id: "ok", label: "Conciliadas", icon: <CircleCheck size={19} />, display: String(count("conciliada")), info: <p>El costo del servicio y la cuenta por pagar coinciden con lo que confirma el proveedor.</p>, matches: (row) => row.reconciliation_status === "conciliada" },
    { id: "unlinked", label: "Sin proveedor vinculado", icon: <Link2Off size={19} />, display: String(count("sin_proveedor")), info: <p>La agencia aún no vincula el proveedor externo con un proveedor de su catálogo, así que el costo no genera cuenta por pagar. Vincúlalo en Configuración › Políticas comerciales.</p>, matches: (row) => row.reconciliation_status === "sin_proveedor" },
  ];
  const filters: FilterConfig<ThirdPartyBookingRow>[] = [
    { id: "provider", label: "Proveedor", options: [...new Set(data.rows.map((row) => row.provider))].map((value) => ({ value, label: value })), value: (row) => row.provider },
  ];
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="inline-flex items-center gap-1.5 text-[13px] text-fg-2">
          Compara el costo de cada reserva con lo que confirma el proveedor externo.
          <InfoTip>La conciliación también corre sola cada día a las 05:20. Si el proveedor confirma otro monto, la reserva queda con diferencia hasta que aceptes su monto.</InfoTip>
        </p>
        <ReconcileButton disabled={!data.available} />
      </div>
      {!data.provider_linked && <p className="rounded-control bg-surface-2 px-3 py-2 text-[13px] text-fg-2">Vincula el proveedor externo en Configuración › Políticas comerciales para que sus costos generen cuentas por pagar.</p>}
      <DataTable screen="finanzas-proveedores-terceros" rows={data.rows} columns={columns} getKey={(row) => row.id} entityLabel="reservas" searchText={(row) => `${row.summary} ${row.provider} ${row.pnr ?? ""} ${row.reservation_code ?? ""}`} searchPlaceholder="Buscar hotel, localizador o reserva" metrics={metrics} filters={filters} emptyTitle="Aún no hay reservas con proveedores externos" />
    </div>
  );
}
