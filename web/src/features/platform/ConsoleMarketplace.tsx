"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { BadgePercent, CircleSlash, Clock, ReceiptText, Settings2 } from "lucide-react";
import Link from "next/link";
import { saveMarketplaceSettings } from "@/app/plataforma/(consola)/marketplace/actions";
import { DataTable } from "@/components/table/DataTable";
import type { MetricFilter } from "@/components/table/types";
import { InfoTip } from "@/components/ui/InfoTip";
import { SelectField } from "@/components/ui/SelectField";
import { TextField } from "@/components/ui/TextField";
import { StatusPill } from "@/features/growth/GrowthUi";
import { formatMoney, lowerFirst } from "@/lib/format";
import { ConsoleAction } from "./ConsoleAction";

interface Option {
  value: string;
  label: string;
}

export interface MarketplacePolicy {
  fee_pct: string;
  period: string;
  min_fee: string;
  fee_invoice: string;
  defaults: { fee_pct: string; period: string; min_fee: string; fee_invoice: string };
  fee_currency: string;
  max_fee_pct: number;
  options: { periods: Option[]; fee_invoices: Option[] };
}

export interface ConsoleSettlement {
  id: string;
  code: string;
  period_label: string;
  period_from: string;
  currency: string;
  orders_count: number;
  gross_amount: string;
  net_amount: string;
  platform_fee_amount: string;
  fee_status: string;
  fee_status_label: string;
  seller: { name: string; code: string };
  reseller: { name: string; code: string };
  invoice: { id: string; number: string } | null;
}

export interface ConsoleMarketplaceOverview {
  settlements: ConsoleSettlement[];
  pending: { orders: number; fee: string };
  agencies: number;
  policy: MarketplacePolicy;
}

export function MarketplaceSettingsAction({ policy }: { policy: MarketplacePolicy }) {
  const product = useProduct();
  return (
    <ConsoleAction id="ajustes-marketplace" label="Ajustes" icon={<Settings2 size={15} />} size="sm" title="Ajustes del mercado entre agencias" description="Cómo se liquidan las ventas entre agencias y cómo se cobra la tarifa de plataforma al vendedor." submitLabel="Guardar" action={saveMarketplaceSettings}>
      <TextField label="Tarifa de plataforma (%)" name="fee_pct" type="number" step="0.01" min={0} max={policy.max_fee_pct} required defaultValue={policy.fee_pct} hint={`De 0 a ${policy.max_fee_pct} %. La spec 19 propone ${Number(policy.defaults.fee_pct)} %. Se aplica a las alianzas que se pidan desde ahora; las vigentes conservan la suya.`} />
      <SelectField label="Periodo de liquidación" name="period" options={policy.options.periods} defaultValue={policy.period} hint="Las ventas confirmadas de cada alianza se liquidan al terminar el periodo. Mensual por defecto, como pide la spec." />
      <TextField label={`Mínimo para facturar (${policy.fee_currency})`} name="min_fee" type="number" step="0.01" min={0} required defaultValue={policy.min_fee} hint="Si la tarifa del vendedor no llega a este monto, se acumula para el siguiente periodo. Con 0 se factura siempre." />
      <SelectField label="Comprobante de la tarifa" name="fee_invoice" options={policy.options.fee_invoices} defaultValue={policy.fee_invoice} hint={`Por defecto ${product.name} la factura en la suscripción del vendedor (serie FQ01, tipo Manual). Con «Solo se registra» queda anotada en la liquidación.`} />
    </ConsoleAction>
  );
}

export function ConsoleSettlementsTable({ overview }: { overview: ConsoleMarketplaceOverview }) {
  const metrics: MetricFilter<ConsoleSettlement>[] = [
    { id: "pending", label: "Tarifa por facturar", icon: <Clock size={19} />, info: <p>Liquidaciones cuya tarifa espera la próxima corrida o no llega al mínimo para facturar. Además hay {overview.pending.orders} ventas confirmadas que entran en el periodo en curso.</p>, matches: (row) => row.fee_status === "por_facturar" },
    { id: "billed", label: "Facturadas", icon: <ReceiptText size={19} />, info: <p>Tarifas ya incluidas en una factura de la suscripción del vendedor.</p>, matches: (row) => row.fee_status === "facturada" },
    { id: "free", label: "Sin tarifa o solo registro", icon: <CircleSlash size={19} />, info: <p>Liquidaciones sin tarifa (alianzas al 0 %) o con la tarifa solo anotada porque la consola eligió no facturarla.</p>, matches: (row) => row.fee_status === "sin_cargo" || row.fee_status === "solo_registro" },
    { id: "agencies", label: "Agencias que publican", icon: <BadgePercent size={19} />, display: String(overview.agencies), info: <p>Agencias con al menos una publicación activa en el mercado entre agencias en este momento.</p>, matches: () => true },
  ];
  return (
    <DataTable
      screen="plataforma-marketplace"
      rows={overview.settlements}
      getKey={(row) => row.id}
      entityLabel="liquidaciones"
      searchText={(row) => `${row.code} ${row.seller.name} ${row.reseller.name} ${row.invoice?.number ?? ""}`}
      searchPlaceholder="Buscar liquidación o agencia"
      metrics={metrics}
      sorts={[{ id: "period", label: "Periodo", type: "date", value: (row) => row.period_from }]}
      emptyTitle="Aún no hay liquidaciones del mercado entre agencias"
      columns={[
        { id: "code", header: "Liquidación", mobile: "title", cell: (row) => <span><b className="font-mono text-[12.5px]">{row.code}</b><span className="block text-[12px] text-fg-3 first-letter:uppercase">{row.period_label}</span></span> },
        { id: "seller", header: "Vende", cell: (row) => <span className="text-[13px]">{row.seller.name}<span className="block text-[12px] text-fg-3">{row.seller.code}</span></span> },
        { id: "reseller", header: "Revende", cell: (row) => <span className="text-[13px]">{row.reseller.name}<span className="block text-[12px] text-fg-3">{row.reseller.code}</span></span> },
        { id: "net", header: "Entre agencias", align: "right", cell: (row) => <span className="text-[13px] font-semibold">{formatMoney(row.net_amount, row.currency)}<span className="block text-[11.5px] font-normal text-fg-3">{row.orders_count} {row.orders_count === 1 ? "venta" : "ventas"} · {formatMoney(row.gross_amount, row.currency)}</span></span> },
        { id: "fee", header: "Tarifa", align: "right", cell: (row) => <span className="text-[13px]">{formatMoney(row.platform_fee_amount, row.currency)}</span> },
        { id: "status", header: "Estado de la tarifa", mobile: "detail", cell: (row) => <span className="flex flex-col items-start gap-0.5"><StatusPill status={row.fee_status} label={row.fee_status_label} />{row.invoice && <Link href={`/plataforma/facturacion/facturas/${encodeURIComponent(row.invoice.id)}`} className="font-mono text-[11.5px] text-accent hover:underline">{row.invoice.number}</Link>}</span> },
      ]}
    />
  );
}

export function MarketplacePolicyNote({ policy }: { policy: MarketplacePolicy }) {
  const product = useProduct();
  const period = policy.options.periods.find((option) => option.value === policy.period)?.label ?? policy.period;
  const invoice = policy.options.fee_invoices.find((option) => option.value === policy.fee_invoice)?.label ?? policy.fee_invoice;
  return (
    <p className="mt-3 flex flex-wrap items-center gap-1.5 px-1 text-[12.5px] text-fg-3">
      Tarifa {Number(policy.fee_pct)} % · liquidación {period.toLowerCase()} · mínimo {formatMoney(policy.min_fee, policy.fee_currency)} · {lowerFirst(invoice)}.
      <InfoTip label="Cómo se liquida el mercado entre agencias">La tarea PLT-MKP-1 corre a diario a las 04:30 y liquida los periodos ya cerrados: agrupa las ventas confirmadas de cada alianza, las marca como liquidadas y avisa a las dos agencias. Lo que una agencia debe a la otra va directo entre ellas, con su cuenta por cobrar y por pagar en Finanzas; {product.name} solo cobra su tarifa al vendedor. Las ventas en dólares se facturan en soles con el último tipo de cambio de la agencia que vende.</InfoTip>
    </p>
  );
}
