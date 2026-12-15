"use client";

import { CircleAlert, CircleCheck, Coins, Lock, Scale, TriangleAlert } from "lucide-react";
import { PROFIT_CSV } from "@/lib/finance-csv";
import Link from "next/link";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { cn } from "@/lib/cn";
import type { ProfitabilityOverview, ProfitRow } from "@/lib/finance";
import { formatDate, formatMoney, formatPercent } from "@/lib/format";
import { statusLabel } from "@/lib/tone";

const BAND = { ok: { tone: "ok", label: "En meta" }, warn: { tone: "warn", label: "Vigilar" }, bad: { tone: "bad", label: "Bajo mínimo" } } as const;

const unique = (values: string[]) => [...new Set(values)].sort((a, b) => a.localeCompare(b, "es"));

function MarginMeter({ row, target }: { row: ProfitRow; target: number }) {
  const width = Math.max(0, Math.min(100, (row.margin_pct / (target * 2)) * 100));
  return (
    <div className="group grid w-[140px] gap-1" title={`Meta ${target} %`}>
      <span className={cn("font-mono text-[13px] font-semibold", row.band === "ok" ? "text-ok" : row.band === "warn" ? "text-warn" : "text-bad")}>{formatPercent(row.margin_pct)}</span>
      <span className="relative h-1.5 overflow-hidden rounded-full bg-surface-2">
        <span className={cn("absolute inset-y-0 left-0 origin-left rounded-full transition-[filter] duration-300 group-hover:brightness-110 motion-safe:animate-[fill-x_700ms_cubic-bezier(0.22,1,0.36,1)_backwards]", row.band === "ok" ? "bg-ok" : row.band === "warn" ? "bg-warn" : "bg-bad")} style={{ width: `${width}%` }} />
        <span className="absolute inset-y-0 left-1/2 w-px bg-fg-3/60" />
      </span>
    </div>
  );
}

export function ProfitabilityTable({ data }: { data: ProfitabilityOverview }) {
  const { rows, target, floor, kpis } = data;

  const columns: Column<ProfitRow>[] = [
    {
      id: "reservation",
      header: "Reserva",
      mobile: "title",
      cell: (row) => (
        <div className="min-w-0">
          <Link href={`/reservas/${row.code}`} className="font-semibold hover:underline">
            {row.title}
          </Link>
          {row.settled_at && (
            <span title={`Liquidada el ${formatDate(row.settled_at)}`}>
              <Badge tone="ok" className="ml-2">
                Liquidada
              </Badge>
            </span>
          )}
          <small className="block text-xs text-fg-3">
            {row.code} · {row.client} · {row.channel}
          </small>
        </div>
      ),
    },
    { id: "income", header: "Ingreso", align: "right", cell: (row) => <span className="font-mono text-[13px]">{formatMoney(row.income_pen)}</span> },
    { id: "cost", header: "Costo", align: "right", cell: (row) => <span className="font-mono text-[13px] text-fg-2" title={[row.extra_cost_pen > 0 ? `Incluye ${formatMoney(row.extra_cost_pen)} de costos adicionales aprobados` : null, (row.field_cost_pen ?? 0) > 0 ? `Incluye ${formatMoney(row.field_cost_pen ?? 0)} de viáticos rendidos por guías` : null].filter(Boolean).join(" · ") || undefined}>{formatMoney(row.cost_pen)}</span> },
    { id: "margin", header: "Margen bruto", align: "right", cell: (row) => <span className="font-mono text-[13px] font-semibold">{formatMoney(row.margin_pen)}</span> },
    { id: "commissions", header: "Comisiones", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px] text-fg-2">{row.commissions_pen > 0 ? formatMoney(row.commissions_pen) : "—"}</span> },
    { id: "gateway", header: "Pasarela", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px] text-fg-2" title="Comisión, IGV de la comisión y margen de cambio de los cobros con tarjeta">{row.gateway_fees_pen > 0 ? formatMoney(row.gateway_fees_pen) : "—"}</span> },
    { id: "net", header: "Utilidad neta", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px]">{formatMoney(row.net_pen)}</span> },
    { id: "pct", header: "Margen", cell: (row) => <MarginMeter row={row} target={target} /> },
    { id: "band", header: "Semáforo", cell: (row) => <Badge tone={BAND[row.band].tone}>{BAND[row.band].label}</Badge> },
    {
      id: "actions",
      header: "",
      mobile: "hidden",
      align: "right",
      cell: (row) => (
        <RowActions>
          <RowIcon tone="neutral" label="Rentabilidad y liquidación" icon={<Scale size={15} />} href={`/finanzas/rentabilidad/${row.code}`} opensRow={false} />
          <RowIcon tone="view" label="Ver reserva" href={`/reservas/${row.code}`} />
        </RowActions>
      ),
    },
  ];

  const metrics: MetricFilter<ProfitRow>[] = [
    { id: "margin", label: "Margen bruto", icon: <Coins size={19} />, display: formatMoney(kpis.margin_pen, "PEN", { compact: true }), note: `Ingresos ${formatMoney(kpis.income_pen, "PEN", { compact: true })} · utilidad neta ${formatMoney(kpis.net_pen, "PEN", { compact: true })}`, info: <p>Ingresos menos costos de las reservas vigentes, en soles: venta neta sin IGV menos servicios no cancelados y costos adicionales aprobados. La nota resta además las comisiones ({formatMoney(kpis.commissions_pen, "PEN", { compact: true })}) y lo que se llevaron las pasarelas de pago ({formatMoney(kpis.gateway_fees_pen, "PEN", { compact: true })}) para la utilidad neta.</p>, matches: () => true },
    { id: "ok", label: "En meta", icon: <CircleCheck size={19} />, note: `Margen promedio ${formatPercent(kpis.margin_pct)} · meta ${target} %`, info: <p>Reservas cuyo margen llega a la meta de {target} %. La nota muestra el margen bruto sobre ingresos de todas las reservas; la meta y el mínimo se configuran en Tesorería › Parámetros.</p>, matches: (row) => row.band === "ok" },
    { id: "warn", label: "Vigilar", icon: <CircleAlert size={19} />, note: `Entre ${floor} % y ${target} %`, info: <p>Reservas con margen por debajo de la meta pero sobre el mínimo de {floor} %.</p>, matches: (row) => row.band === "warn" },
    { id: "bad", label: "Bajo mínimo", icon: <TriangleAlert size={19} />, note: `Menos de ${floor} %`, info: <p>Reservas con margen por debajo del mínimo de {floor} %.</p>, matches: (row) => row.band === "bad" },
    { id: "settled", label: "Liquidadas", icon: <Lock size={19} />, info: <p>Reservas con la liquidación cerrada: su margen ya no cambia.</p>, matches: (row) => row.settled_at !== null },
  ];

  const filters: FilterConfig<ProfitRow>[] = [
    { id: "owner", label: "Responsable", options: unique(rows.map((row) => row.owner)).map((value) => ({ value, label: value })), value: (row) => row.owner },
    { id: "channel", label: "Canal", options: unique(rows.map((row) => row.channel)).map((value) => ({ value, label: value })), value: (row) => row.channel },
    { id: "status", label: "Estado", options: unique(rows.map((row) => row.status)).map((value) => ({ value, label: statusLabel(value) })), value: (row) => row.status },
    { id: "settled", label: "Liquidación", options: [{ value: "si", label: "Liquidada" }, { value: "no", label: "Sin liquidar" }], value: (row) => (row.settled_at ? "si" : "no") },
  ];

  const sorts: SortOption<ProfitRow>[] = [
    { id: "income", label: "Ingreso", type: "number", value: (row) => row.income_pen },
    { id: "margin", label: "Margen bruto", type: "number", value: (row) => row.margin_pen },
    { id: "pct", label: "Margen %", type: "number", value: (row) => row.margin_pct },
  ];

  return (
    <DataTable
      screen="finanzas-rentabilidad"
      csv={PROFIT_CSV}
      rows={rows}
      columns={columns}
      getKey={(row) => row.code}
      entityLabel="reservas"
      searchText={(row) => `${row.code} ${row.title} ${row.client} ${row.owner}`}
      searchPlaceholder="Buscar reserva, cliente o asesor"
      metrics={metrics}
      filters={filters}
      sorts={sorts}
    />
  );
}
