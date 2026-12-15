"use client";

import { AlertTriangle, Ban, CircleCheck, CircleDollarSign, FileSearch, Pencil, RefreshCw, SearchX, Trash2, Upload } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { deleteOtaSettlement, importOtaSettlement, rematchOtaSettlement, resolveOtaDifference, updateOtaSettlement } from "@/app/(backoffice)/finanzas/liquidaciones-ota/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowIcon } from "@/components/table/RowActions";
import { Button } from "@/components/ui/Button";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { DateField } from "@/components/ui/DateField";
import { FilePicker } from "@/components/ui/FilePicker";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { StatusPill } from "@/features/growth/GrowthUi";
import { cn } from "@/lib/cn";
import { formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { REASON_GROUPS, type OtaSettlement, type OtaSettlementLine, type OtaSettlementOverview } from "@/lib/ota-settlements";
import type { StepResult } from "@/lib/server/resource";

const initial: StepResult = { message: null, done: false };
const BASE = "/finanzas/liquidaciones-ota";
const GROUP_ICONS = [CircleDollarSign, AlertTriangle, SearchX, Ban];

const money = (value: string | null, currency: string) => (value === null ? "—" : formatMoney(value, currency));

export function ImportOtaSettlementAction({ overview }: { overview: OtaSettlementOverview }) {
  const router = useRouter();
  return (
    <PanelAction<StepResult>
      label="Importar liquidación"
      icon={<Upload size={16} />}
      variant="primary"
      formId="ota-settlement-import"
      title="Importar liquidación de OTA"
      description="Sube el archivo de pago que descargas de la extranet de la OTA. Cada línea se cruza sola con su reserva y solo quedan por resolver las diferencias reales."
      submitLabel="Importar y cruzar"
      action={importOtaSettlement}
      initial={initial}
      successToast={(state) => (state.message ? `Liquidación ${state.message} importada.` : "Liquidación importada.")}
      onDone={(state) => state.message && router.push(`${BASE}/${state.message}`)}
    >
      {() => (
        <>
          <SelectField label="Conexión con la OTA" name="connection" options={overview.connections.map((item) => ({ value: item.value, label: item.label, hint: item.hint }))} defaultValue={overview.connections[0]?.value} />
          <FilePicker label="Archivo de la liquidación" accept=".csv,.txt,.xlsx" formats="CSV, TXT o XLSX" maxKb={4096} />
          <div className="grid grid-cols-2 gap-3">
            <TextField label="Referencia del pago" name="payout_ref" maxLength={120} hint="La del depósito o el número de liquidación." />
            <DateField label="Fecha del pago" name="payout_date" />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <DateField label="Viajes desde" name="period_from" hint="Vacío: la primera fecha del archivo." />
            <DateField label="Viajes hasta" name="period_to" hint="Vacío: la última fecha del archivo." />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <TextField label="Moneda" name="currency" maxLength={3} placeholder="USD" hint="Vacío: la que trae el archivo." />
            <TextField label="Total declarado" name="declared_total" type="number" step="0.01" min={0} hint="Para comparar con la suma de las líneas." />
          </div>
          <div className="rounded-xl bg-surface-2 px-3.5 py-2.5">
            <span className="mb-1 block text-[12px] font-semibold text-fg-3">Columnas que se reconocen</span>
            <p className="text-[12px] text-fg-2">Referencia de la reserva (Booking Reference, Reference) y el neto (Net Amount, Payout), o el bruto y la comisión. Opcionales: fecha de viaje y moneda. Las filas de total se ignoran.</p>
          </div>
        </>
      )}
    </PanelAction>
  );
}

export function ResolveDifferenceAction({ line, resolutions }: { line: OtaSettlementLine; resolutions: Record<string, string> }) {
  const options = ["aceptada", "ajustada", "descartada"].map((value) => ({ value, label: resolutions[value] ?? value }));
  return (
    <PanelAction<StepResult>
      label="Resolver"
      formId={`resolver-${line.id}`}
      title={`Resolver ${line.ota_booking_ref}`}
      description={line.reason_label ?? undefined}
      submitLabel="Cerrar la diferencia"
      action={resolveOtaDifference}
      initial={initial}
      successToast="Diferencia cerrada."
      trigger={(open) => <Button size="sm" variant="secondary" onClick={open}>Resolver</Button>}
    >
      {() => (
        <>
          <input type="hidden" name="id" value={line.id} />
          <dl className="grid grid-cols-3 gap-2 text-center">
            {[
              { label: "La OTA pagó", value: money(line.net_amount, line.currency) },
              { label: "Esperado", value: money(line.expected_net, line.currency) },
              { label: "Diferencia", value: money(line.difference_amount, line.currency), tone: "text-bad" },
            ].map((item) => (
              <div key={item.label} className="lift rounded-xl bg-surface-2 px-2 py-2.5">
                <dt className="text-[11px] text-fg-3">{item.label}</dt>
                <dd className={cn("text-[14px] font-bold", item.tone)}>{item.value}</dd>
              </div>
            ))}
          </dl>
          <ChoiceGroup label="Cómo se resuelve" name="resolution" options={options} defaultValue="aceptada" hint="Aceptada: el monto de la OTA es correcto. Ajustada: acordaste una corrección con la OTA. Descartada: la línea no corresponde." />
          <TextArea label="Motivo" name="note" required minLength={5} maxLength={500} rows={3} hint="Queda en la auditoría junto con quién la cerró." />
        </>
      )}
    </PanelAction>
  );
}

function differenceCell(line: OtaSettlementLine) {
  const amount = line.difference_amount === null ? null : Number(line.difference_amount);
  return <span className={cn("font-mono text-[13px] font-semibold", amount !== null && amount < 0 ? "text-bad" : "text-fg")}>{money(line.difference_amount, line.currency)}</span>;
}

export function DifferencesTable({ rows, overview, screen = "liquidaciones-ota-diferencias", withSettlement = true }: { rows: OtaSettlementLine[]; overview: OtaSettlementOverview; screen?: string; withSettlement?: boolean }) {
  return (
    <DataTable
      screen={screen}
      rows={rows}
      getKey={(line) => line.id}
      entityLabel="diferencias"
      searchText={(line) => `${line.ota_booking_ref} ${line.reservation ?? ""} ${line.settlement}`}
      searchPlaceholder="Buscar por referencia o reserva"
      metrics={REASON_GROUPS.map((group, index) => {
        const Icon = GROUP_ICONS[index] ?? AlertTriangle;
        return { id: group.id, label: group.label, icon: <Icon size={18} />, info: <p>{group.info}</p>, matches: (line: OtaSettlementLine) => line.reason !== null && group.reasons.includes(line.reason) };
      })}
      filters={[
        { id: "reason", label: "Motivo", options: Object.entries(overview.catalogs.reasons).map(([value, label]) => ({ value, label })), value: (line) => line.reason ?? "" },
        { id: "connection", label: "OTA", options: overview.connections.map((item) => ({ value: item.value, label: item.label })), value: (line) => line.connection.code },
      ]}
      sorts={[{ id: "difference", label: "Diferencia", type: "number", value: (line) => Math.abs(Number(line.difference_amount ?? 0)) }]}
      emptyTitle="No hay diferencias por resolver"
      columns={[
        { id: "ref", header: "Reserva en la OTA", mobile: "title", cell: (line) => <div><p className="font-mono font-semibold">{line.ota_booking_ref}</p><p className="text-[12px] text-fg-3">{line.connection.ota_label}{line.travel_date ? ` · ${formatDate(line.travel_date)}` : ""}</p></div> },
        ...(withSettlement ? [{ id: "settlement", header: "Liquidación", cell: (line: OtaSettlementLine) => <Link href={`${BASE}/${line.settlement}`} className="font-mono text-[13px] text-accent hover:underline">{line.settlement}</Link> }] : []),
        { id: "reason", header: "Motivo", cell: (line) => <span className="flex items-center gap-1 text-[13px]">{line.reason_label}{line.kind === "faltante" && <InfoTip>Reserva confirmada del periodo que no aparece en el archivo de la OTA.</InfoTip>}</span> },
        { id: "paid", header: "Pagó", align: "right", cell: (line) => <span className="font-mono text-[13px]">{money(line.net_amount, line.currency)}</span> },
        { id: "expected", header: "Esperado", align: "right", cell: (line) => <span className="font-mono text-[13px] text-fg-2">{money(line.expected_net, line.currency)}</span> },
        { id: "difference", header: "Diferencia", align: "right", cell: differenceCell },
        { id: "actions", header: "", align: "right", cell: (line) => <div className="flex items-center justify-end gap-2">{line.reservation && <RowIcon tone="view" label={`Ver ${line.reservation}`} href={`/reservas/${line.reservation}`} />}<ResolveDifferenceAction line={line} resolutions={overview.catalogs.resolutions} /></div> },
      ]}
    />
  );
}

export function SettlementsTable({ rows, overview }: { rows: OtaSettlement[]; overview: OtaSettlementOverview }) {
  return (
    <DataTable
      screen="liquidaciones-ota-lista"
      rows={rows}
      getKey={(row) => row.code}
      entityLabel="liquidaciones"
      searchText={(row) => `${row.code} ${row.payout_ref ?? ""} ${row.filename ?? ""} ${row.connection.name}`}
      searchPlaceholder="Buscar por código, pago o archivo"
      metrics={[
        { id: "abierta", label: "Con diferencias", icon: <AlertTriangle size={18} />, matches: (row) => row.status === "abierta", info: <p>Liquidaciones con al menos una diferencia abierta.</p> },
        { id: "conciliada", label: "Conciliadas", icon: <CircleCheck size={18} />, matches: (row) => row.status === "conciliada", info: <p>Todas sus líneas coinciden con su reserva o ya se resolvieron.</p> },
      ]}
      filters={[{ id: "connection", label: "OTA", options: overview.connections.map((item) => ({ value: item.value, label: item.label })), value: (row) => row.connection.code }]}
      sorts={[{ id: "created", label: "Importada", type: "date", value: (row) => row.created_at }]}
      emptyTitle="Todavía no importas liquidaciones"
      columns={[
        { id: "code", header: "Liquidación", mobile: "title", cell: (row) => <div><Link href={`${BASE}/${row.code}`} className="font-mono font-semibold hover:underline">{row.code}</Link><p className="text-[12px] text-fg-3">{row.connection.ota_label}{row.payout_ref ? ` · ${row.payout_ref}` : ""}</p></div> },
        { id: "period", header: "Viajes", cell: (row) => <span className="text-[13px] text-fg-2">{formatDate(row.period_from)} – {formatDate(row.period_to)}</span> },
        { id: "lines", header: "Líneas", align: "right", cell: (row) => <span className="text-[13px]">{row.matched_count}/{row.lines_count}</span> },
        { id: "total", header: "Total", align: "right", cell: (row) => <span className="font-mono text-[13px] font-semibold">{formatMoney(row.lines_total, row.currency)}</span> },
        { id: "status", header: "Estado", cell: (row) => <div><StatusPill status={row.status === "conciliada" ? "conectado" : "error"} label={row.status_label} />{row.open_count > 0 && <p className="mt-1 text-[11.5px] text-fg-3">{row.open_count} por resolver</p>}</div> },
        { id: "view", header: "", align: "right", cell: (row) => <RowIcon tone="view" label={`Ver ${row.code}`} href={`${BASE}/${row.code}`} /> },
      ]}
    />
  );
}

export function SettlementLinesTable({ rows, overview }: { rows: OtaSettlementLine[]; overview: OtaSettlementOverview }) {
  return (
    <DataTable
      screen="liquidaciones-ota-lineas"
      rows={rows}
      getKey={(line) => line.id}
      entityLabel="líneas"
      searchText={(line) => `${line.ota_booking_ref} ${line.reservation ?? ""}`}
      searchPlaceholder="Buscar por referencia o reserva"
      metrics={[
        { id: "conciliada", label: "Conciliadas", icon: <CircleCheck size={18} />, matches: (line) => line.status === "conciliada", info: <p>Líneas cuyo neto coincide con el de su reserva dentro de la tolerancia de la conexión.</p> },
        { id: "diferencia", label: "Por resolver", icon: <AlertTriangle size={18} />, matches: (line) => line.status === "diferencia", info: <p>Diferencias abiertas: quedan registradas hasta que alguien las cierra con un motivo.</p> },
        { id: "resuelta", label: "Resueltas", icon: <FileSearch size={18} />, matches: (line) => line.status === "resuelta", info: <p>Diferencias cerradas por una persona o pagadas en una liquidación posterior.</p> },
      ]}
      filters={[{ id: "reason", label: "Motivo", options: Object.entries(overview.catalogs.reasons).map(([value, label]) => ({ value, label })), value: (line) => line.reason ?? "" }]}
      sorts={[{ id: "line", label: "Línea", type: "number", value: (line) => line.line_no }]}
      emptyTitle="La liquidación no tiene líneas"
      columns={[
        { id: "ref", header: "Reserva en la OTA", mobile: "title", cell: (line) => <div><p className="font-mono font-semibold">{line.ota_booking_ref}</p><p className="text-[12px] text-fg-3">{line.kind === "faltante" ? "No viene en el archivo" : `Línea ${line.line_no}`}{line.travel_date ? ` · ${formatDate(line.travel_date)}` : ""}</p></div> },
        { id: "reservation", header: "Reserva", cell: (line) => (line.reservation ? <Link href={`/reservas/${line.reservation}`} className="font-mono text-[13px] text-accent hover:underline">{line.reservation}</Link> : <span className="text-fg-3">—</span>) },
        { id: "paid", header: "Pagó", align: "right", cell: (line) => <span className="font-mono text-[13px]">{money(line.net_amount, line.currency)}</span> },
        { id: "expected", header: "Esperado", align: "right", cell: (line) => <span className="font-mono text-[13px] text-fg-2">{money(line.expected_net, line.currency)}</span> },
        { id: "difference", header: "Diferencia", align: "right", cell: differenceCell },
        {
          id: "status",
          header: "Estado",
          cell: (line) => (
            <div>
              <StatusPill status={line.status === "conciliada" ? "conectado" : line.status === "resuelta" ? "pausado" : "error"} label={line.status_label} />
              {line.reason_label && <p className="mt-1 text-[11.5px] text-fg-3">{line.reason_label}</p>}
              {line.resolution_label && (
                <p className="mt-0.5 flex items-center gap-1 text-[11.5px] text-fg-2">
                  {line.resolution_label}
                  <InfoTip>{[line.resolution_note, line.settled_in ? `Pagada en ${line.settled_in}.` : null, line.resolved_by && line.resolved_at ? `${line.resolved_by} · ${formatDateTime(line.resolved_at)}` : null].filter(Boolean).join(" ")}</InfoTip>
                </p>
              )}
            </div>
          ),
        },
        { id: "actions", header: "", align: "right", cell: (line) => (line.status === "diferencia" ? <ResolveDifferenceAction line={line} resolutions={overview.catalogs.resolutions} /> : null) },
      ]}
    />
  );
}

export function SettlementActions({ settlement }: { settlement: OtaSettlement }) {
  return (
    <>
      <PanelAction<StepResult>
        label="Volver a cruzar"
        icon={<RefreshCw size={16} />}
        formId={`recruzar-${settlement.code}`}
        title="Volver a cruzar la liquidación"
        description="Útil cuando llegó después una reserva que la OTA ya había pagado. Las diferencias cerradas por una persona se conservan."
        submitLabel="Volver a cruzar"
        action={rematchOtaSettlement}
        initial={initial}
        successToast="Liquidación cruzada de nuevo."
      >
        {() => <input type="hidden" name="code" value={settlement.code} />}
      </PanelAction>
      <PanelAction<StepResult>
        label="Editar"
        icon={<Pencil size={16} />}
        formId={`editar-${settlement.code}`}
        title={`Editar ${settlement.code}`}
        description="Datos del pago para identificarlo en el banco. Las líneas no cambian."
        submitLabel="Guardar cambios"
        action={updateOtaSettlement}
        initial={initial}
      >
        {() => (
          <>
            <input type="hidden" name="code" value={settlement.code} />
            <TextField label="Referencia del pago" name="payout_ref" maxLength={120} defaultValue={settlement.payout_ref ?? undefined} />
            <DateField label="Fecha del pago" name="payout_date" defaultValue={settlement.payout_date} />
            <TextField label="Total declarado" name="declared_total" type="number" step="0.01" min={0} defaultValue={settlement.declared_total ?? undefined} hint={`Suma de las líneas: ${formatMoney(settlement.lines_total, settlement.currency)}.`} />
          </>
        )}
      </PanelAction>
      <PanelAction<StepResult>
        label="Eliminar"
        icon={<Trash2 size={16} />}
        variant="ghost"
        formId={`eliminar-${settlement.code}`}
        title={`Eliminar ${settlement.code}`}
        description="Se borran la liquidación y sus líneas. Si cerró reservas sin pagar de liquidaciones anteriores, esas diferencias vuelven a quedar abiertas. Queda en la auditoría."
        submitLabel="Eliminar liquidación"
        action={deleteOtaSettlement}
        initial={initial}
        successToast="Liquidación eliminada."
      >
        {() => <input type="hidden" name="code" value={settlement.code} />}
      </PanelAction>
    </>
  );
}
