"use client";

import { Ban, Banknote, CalendarClock, CircleCheck, Coins, HandCoins, Paperclip, Pencil, Plus, ReceiptText, Smartphone, Trash2, Undo2, UsersRound, WifiOff } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { addAdvanceExpense, deliverAdvance, removeAdvanceExpense, settleAdvance, updateAdvance, voidAdvance, type AdvanceState } from "@/app/(backoffice)/operaciones/viaticos/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { DateField } from "@/components/ui/DateField";
import { FilePicker } from "@/components/ui/FilePicker";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction, type PanelActionState } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { ADVANCE_TONE, type CashAdvanceDetail, type CashAdvanceExpense, type CashAdvanceList, type CashAdvanceOptions, type CashAdvanceRow } from "@/lib/cash-advances";
import { cn } from "@/lib/cn";
import { formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { Meter } from "./OpsBits";

const initial: PanelActionState = { message: null, done: false };
const deliverInitial: AdvanceState = { message: null, done: false, warnings: [] };
const href = (id: string) => `/operaciones/viaticos/${id}`;

function ErrorLine({ message }: { message: string | null }) {
  return message ? <p className="text-[13px] font-medium text-bad">{message}</p> : null;
}

export function AdvanceStatus({ row }: { row: Pick<CashAdvanceRow, "status" | "status_label"> }) {
  return <Badge tone={ADVANCE_TONE[row.status]}>{row.status_label}</Badge>;
}

export function DeliverAdvanceAction({ options, guide }: { options: CashAdvanceOptions; guide?: string }) {
  const router = useRouter();
  const [target, setTarget] = useState<"orden" | "salida">("orden");
  const [guideId, setGuideId] = useState(guide ?? "");
  const [account, setAccount] = useState(options.accounts.find((row) => row.kind === "petty_cash")?.value ?? options.accounts[0]?.value ?? "");
  const [acknowledge, setAcknowledge] = useState(false);
  const currency = options.accounts.find((row) => row.value === account)?.currency ?? "PEN";
  const pool = target === "orden" ? options.orders : options.departures;
  const mine = guideId ? pool.filter((row) => row.guides.includes(guideId)) : pool;
  const targets = (mine.length > 0 ? mine : pool).map((row) => ({ value: row.value, label: row.label, hint: formatDate(row.date) }));
  return (
    <PanelAction<AdvanceState>
      label="Entregar viático"
      icon={<HandCoins size={16} />}
      variant="primary"
      formId="viatico-entregar"
      title="Entregar viático al guía"
      description="Sale de la caja o cuenta que elijas y queda como egreso en Tesorería."
      submitLabel={acknowledge ? "Entregar de todos modos" : "Entregar"}
      action={deliverAdvance}
      initial={deliverInitial}
      successToast="Viático entregado."
      onDone={(state) => (state.id ? router.push(href(state.id)) : router.refresh())}
    >
      {(state) => (
        <>
          <SelectField label="Guía" name="guide_id" options={options.guides.map((row) => ({ value: row.value, label: row.label, hint: row.status === "vacaciones" ? "De vacaciones" : undefined }))} value={guideId} onChange={setGuideId} searchable placeholder="Elige al guía" />
          <ChoiceGroup label="Para" name="target_kind" options={[{ value: "orden", label: "Una orden operativa" }, { value: "salida", label: "Una salida compartida" }]} defaultValue="orden" onChange={(value) => setTarget(value === "salida" ? "salida" : "orden")} />
          <SelectField key={target} label={target === "orden" ? "Orden" : "Salida"} name={target === "orden" ? "order" : "shared_departure"} options={targets} searchable placeholder={target === "orden" ? "Elige la orden" : "Elige la salida"} hint={guideId && mine.length === 0 ? "El guía no está asignado a ninguna; se muestran todas." : "Se listan primero las del guía elegido."} />
          <SelectField label="Sale de" name="account" options={options.accounts.map((row) => ({ value: row.value, label: row.label }))} value={account} onChange={setAccount} hint="Caja chica o cuenta bancaria; las pasarelas de pago no entregan efectivo." />
          <input type="hidden" name="currency" value={currency} />
          <div className="grid grid-cols-2 gap-3">
            <TextField label={`Monto (${currency})`} name="amount" type="number" inputMode="decimal" min={0.01} step="0.01" required placeholder="350.00" />
            <TextField label="Costo previsto en efectivo" name="expected_amount" type="number" inputMode="decimal" min={0} step="0.01" placeholder="Opcional" tip={`Si lo entregado supera el ${options.cap_pct} % de este monto, te pedimos confirmar. El tope se cambia en Configuración › Operaciones.`} />
          </div>
          <TextField label="Para qué es" name="purpose" required minLength={3} maxLength={200} placeholder="Entradas a Machu Picchu y almuerzo del grupo" />
          <TextArea label="Nota (opcional)" name="note" rows={2} maxLength={300} />
          {(state.warnings?.length ?? 0) > 0 && (
            <div className="rounded-tile border border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_8%,var(--surface))] px-3.5 py-3 text-[13px]">
              <p className="mb-1.5 font-semibold text-warn">Revisa antes de entregar</p>
              <ul className="mb-2 grid gap-1 text-fg-2">
                {state.warnings?.map((note) => <li key={note}>{note}</li>)}
              </ul>
              <SwitchField label="Lo revisé, entregar igual" name="acknowledge" checked={acknowledge} onCheckedChange={setAcknowledge} hint="Queda registrado en el viático quién lo aceptó y qué avisos tenía." />
            </div>
          )}
          <ErrorLine message={state.message} />
        </>
      )}
    </PanelAction>
  );
}

function PendingByGuide({ rows, today }: { rows: CashAdvanceRow[]; today: string }) {
  const groups = useMemo(() => {
    const map = new Map<string, { guide: string; currency: string; advances: number; delivered: number; spent: number; oldest: string }>();
    for (const row of rows.filter((item) => item.open)) {
      const key = `${row.guide_id}-${row.currency}`;
      const group = map.get(key) ?? { guide: row.guide, currency: row.currency, advances: 0, delivered: 0, spent: 0, oldest: row.date };
      group.advances += 1;
      group.delivered += row.amount;
      group.spent += row.spent;
      if (row.date < group.oldest) group.oldest = row.date;
      map.set(key, group);
    }
    return [...map.entries()].sort((a, b) => b[1].delivered - b[1].spent - (a[1].delivered - a[1].spent));
  }, [rows]);
  if (groups.length === 0) return <p className="px-1 py-6 text-center text-[13px] text-fg-3">Ningún guía tiene viáticos por rendir.</p>;
  return (
    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
      {groups.map(([key, group]) => (
        <li key={key} className="lift rounded-tile border border-line bg-surface px-4 py-3.5">
          <div className="mb-2 flex items-center justify-between gap-2">
            <b className="truncate text-[14px] font-semibold">{group.guide}</b>
            {group.oldest < today && <Badge tone="bad">Servicio pasado</Badge>}
          </div>
          <p className="text-[22px] font-bold leading-tight">{formatMoney(group.delivered - group.spent, group.currency)}</p>
          <p className="mb-2 text-[12px] text-fg-3">
            por rendir de {formatMoney(group.delivered, group.currency)} en {group.advances} {group.advances === 1 ? "viático" : "viáticos"}
          </p>
          <Meter value={group.spent} total={group.delivered} tone="ok" label="Rendido" />
        </li>
      ))}
    </ul>
  );
}

export function CashAdvancesTable({ data, today, initialSearch }: { data: CashAdvanceList; today: string; initialSearch?: string }) {
  const columns: Column<CashAdvanceRow>[] = [
    {
      id: "advance",
      header: "Viático",
      mobile: "title",
      cell: (row) => (
        <span className="block min-w-0">
          <Link href={href(row.id)} className="block truncate font-semibold hover:underline">
            {row.guide}
          </Link>
          <small className="block truncate text-xs text-fg-3">
            {row.code} · {row.purpose}
          </small>
        </span>
      ),
    },
    {
      id: "target",
      header: "Servicio",
      wideOnly: true,
      cell: (row) => (
        <span className="block min-w-0 text-[12.5px]">
          <span className="block truncate">{row.target.label}</span>
          <small className="text-fg-3">
            {row.target.kind === "orden" ? "Orden" : "Salida"} {row.target.code} · {formatDate(row.date)}
          </small>
        </span>
      ),
    },
    { id: "amount", header: "Entregado", align: "right", cell: (row) => <b className="font-semibold">{formatMoney(row.amount, row.currency)}</b> },
    {
      id: "spent",
      header: "Rendido",
      cell: (row) => (
        <span className="flex w-[140px] flex-col gap-1 text-[12px]">
          <span className={row.balance < 0 ? "font-semibold text-bad" : "text-fg-2"}>{row.open ? `${formatMoney(row.spent, row.currency)} · ${row.expenses_count} gastos` : row.status === "anulado" ? "—" : formatMoney(row.spent, row.currency)}</span>
          {row.status !== "anulado" && <Meter value={Math.min(row.spent, row.amount)} total={row.amount} tone={row.balance < 0 ? "bad" : "ok"} />}
        </span>
      ),
    },
    { id: "status", header: "Estado", cell: (row) => <AdvanceStatus row={row} /> },
    {
      id: "actions",
      header: "",
      mobile: "hidden",
      align: "right",
      cell: (row) => (
        <RowActions>
          <RowIcon tone="view" label="Ver viático" href={href(row.id)} />
          {data.can.expenses && (row.open ? <RowIcon tone="edit" label="Registrar gastos" href={href(row.id)} icon={<ReceiptText size={15} />} /> : <RowIcon tone="edit" label="Registrar gastos" icon={<ReceiptText size={15} />} disabledHint="Ya está cerrado" />)}
        </RowActions>
      ),
    },
  ];

  const metrics: MetricFilter<CashAdvanceRow>[] = [
    { id: "open", label: "Por rendir", icon: <Coins size={19} />, display: data.metrics.open, note: `${formatMoney(data.metrics.pending_pen, "PEN")} en manos de guías`, info: <p>Viáticos entregados o con gastos registrados que todavía no se cierran. El monto suma lo entregado menos lo rendido, con los dólares pasados a soles al tipo de cambio del día.</p>, matches: (row) => row.open },
    { id: "overdue", label: "Servicio pasado", icon: <CalendarClock size={19} />, display: data.metrics.overdue, note: "La rendición ya debería estar", info: <p>Viáticos abiertos cuyo servicio ya ocurrió. El guía debería haber entregado comprobantes y vuelto.</p>, matches: (row) => row.open && row.date < today },
    { id: "short", label: "Gastó de más", icon: <Banknote size={19} />, note: "Hay que reembolsarle", info: <p>Viáticos abiertos donde los gastos registrados superan lo entregado. Al cerrar la rendición sale un reembolso al guía.</p>, matches: (row) => row.open && row.balance < 0 },
    { id: "settled", label: "Cerrados este mes", icon: <CircleCheck size={19} />, display: data.metrics.settled_month, note: "Rendidos o con vuelto devuelto", info: <p>Rendiciones cerradas desde el primer día del mes, con o sin devolución de saldo.</p>, matches: (row) => row.status === "rendido" || row.status === "saldo_devuelto" },
  ];

  const unique = (values: string[]) => [...new Set(values)];
  const filters: FilterConfig<CashAdvanceRow>[] = [
    { id: "status", label: "Estado", options: unique(data.items.map((row) => row.status)).map((value) => ({ value, label: data.items.find((row) => row.status === value)?.status_label ?? value })), value: (row) => row.status },
    { id: "guide", label: "Guía", options: unique(data.items.map((row) => row.guide)).map((value) => ({ value, label: value })), value: (row) => row.guide },
    { id: "currency", label: "Moneda", options: [{ value: "PEN", label: "Soles" }, { value: "USD", label: "Dólares" }], value: (row) => row.currency },
  ];

  const sorts: SortOption<CashAdvanceRow>[] = [
    { id: "date", label: "Fecha del servicio", type: "date", value: (row) => row.date },
    { id: "pending", label: "Por rendir", type: "number", value: (row) => (row.open ? row.balance : 0) },
  ];

  return (
    <DataTable
      screen="operaciones-viaticos"
      initialSearch={initialSearch}
      rows={data.items}
      columns={columns}
      getKey={(row) => row.id}
      entityLabel="viáticos"
      searchText={(row) => `${row.code} ${row.guide} ${row.purpose} ${row.target.code} ${row.target.label} ${row.target.reservation ?? ""}`}
      searchPlaceholder="Buscar guía, código, orden o reserva"
      metrics={metrics}
      filters={filters}
      sorts={sorts}
      views={[{ id: "guias", label: "Por guía", icon: UsersRound, render: (rows) => <PendingByGuide rows={rows} today={today} /> }]}
      emptyTitle="Todavía no entregas viáticos"
    />
  );
}

export function AdvanceExpenseAction({ advance, options }: { advance: CashAdvanceDetail; options: CashAdvanceOptions }) {
  const [withFile, setWithFile] = useState(false);
  return (
    <PanelAction label="Registrar gasto" icon={<Plus size={15} />} variant="primary" size="sm" formId={`viatico-gasto-${advance.id}`} title="Registrar gasto del viático" description={`${advance.guide} · ${advance.code}`} submitLabel="Registrar" action={addAdvanceExpense.bind(null, advance.id)} initial={initial} successToast="Gasto registrado.">
      {(state) => (
        <>
          <SelectField label="Categoría" name="category" options={options.categories.map((value) => ({ value, label: value }))} placeholder="Elige la categoría" />
          <div className="grid grid-cols-2 gap-3">
            <TextField label={`Monto (${advance.currency})`} name="amount" type="number" inputMode="decimal" min={0.01} step="0.01" required />
            <DateField label="Fecha del gasto" name="spent_on" defaultValue={advance.date} />
          </div>
          <TextField label="Detalle (opcional)" name="description" maxLength={200} placeholder="12 boletos de ingreso" />
          <div className="grid grid-cols-2 gap-3">
            <SelectField label="Comprobante" name="receipt_type" options={options.receipts} clearable placeholder="Sin comprobante" />
            <TextField label="Serie y número" name="series_number" maxLength={40} placeholder="B001-2231" />
          </div>
          <TextField label="Proveedor (opcional)" name="supplier_name" maxLength={150} placeholder="Restaurante Indio Feliz" />
          <SwitchField label="Adjuntar foto del comprobante" name="with_file" checked={withFile} onCheckedChange={setWithFile} hint="Queda como evidencia de la orden, con su huella para verificarla." />
          {withFile && <FilePicker label="Comprobante" accept="image/jpeg,image/png,image/webp,application/pdf" formats="JPG, PNG, WEBP o PDF" maxKb={10240} />}
          <ErrorLine message={state.message} />
        </>
      )}
    </PanelAction>
  );
}

export function ExpenseRemoveAction({ advance, expense }: { advance: CashAdvanceDetail; expense: CashAdvanceExpense }) {
  return (
    <PanelAction label="Retirar gasto" icon={<Trash2 size={15} />} variant="ghost" size="sm" formId={`viatico-retirar-${expense.id}`} title="Retirar gasto" description={`${expense.category} · ${formatMoney(expense.amount, advance.currency)}`} submitLabel="Retirar" action={removeAdvanceExpense.bind(null, advance.id, expense.id)} initial={initial} successToast="Gasto retirado." trigger={(open) => <button type="button" onClick={open} aria-label="Retirar gasto" title="Retirar gasto" className="grid h-8 w-8 place-items-center rounded-lg text-fg-3 transition-colors hover:bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] hover:text-bad"><Trash2 size={15} /></button>}>
      {(state) => (
        <>
          <p className="rounded-tile bg-surface-2 px-3.5 py-3 text-[13px] text-fg-2">El gasto deja de sumar en la rendición, pero sigue en el historial con el motivo. Si tenía comprobante, la evidencia se conserva en la orden.</p>
          <TextArea label="Motivo" name="reason" rows={2} required minLength={5} maxLength={300} placeholder="Se registró dos veces desde la app" />
          <ErrorLine message={state.message} />
        </>
      )}
    </PanelAction>
  );
}

export function SettleAdvanceAction({ advance, options }: { advance: CashAdvanceDetail; options: CashAdvanceOptions }) {
  const difference = Math.round((advance.amount - advance.spent) * 100) / 100;
  const accounts = options.accounts.filter((row) => row.currency === advance.currency).map((row) => ({ value: row.value, label: row.label }));
  const summary = difference > 0 ? `El guía devuelve ${formatMoney(difference, advance.currency)} y entra como ingreso a la cuenta que elijas.` : difference < 0 ? `El guía gastó ${formatMoney(-difference, advance.currency)} de más y sale un reembolso de la cuenta que elijas.` : "Lo gastado cuadra con lo entregado: no hay movimiento de caja.";
  return (
    <PanelAction label="Cerrar rendición" icon={<CircleCheck size={15} />} size="sm" formId={`viatico-cerrar-${advance.id}`} title="Cerrar rendición" description={`${advance.guide} · ${advance.code}`} submitLabel="Cerrar rendición" action={settleAdvance.bind(null, advance.id)} initial={initial} successToast="Rendición cerrada.">
      {(state) => (
        <>
          <div className="grid grid-cols-3 gap-2 text-center text-[12px]">
            <span className="rounded-tile bg-surface-2 px-2 py-2.5"><b className="block text-[15px]">{formatMoney(advance.amount, advance.currency)}</b>Entregado</span>
            <span className="rounded-tile bg-surface-2 px-2 py-2.5"><b className="block text-[15px]">{formatMoney(advance.spent, advance.currency)}</b>Gastado</span>
            <span className={cn("rounded-tile px-2 py-2.5", difference < 0 ? "bg-[color-mix(in_srgb,var(--bad)_10%,var(--surface))] text-bad" : "bg-[color-mix(in_srgb,var(--ok)_10%,var(--surface))] text-ok")}><b className="block text-[15px]">{formatMoney(Math.abs(difference), advance.currency)}</b>{difference < 0 ? "A reembolsar" : "Vuelto"}</span>
          </div>
          <p className="rounded-tile bg-surface-2 px-3.5 py-3 text-[13px] text-fg-2">{summary} Después de cerrar ya no se registran gastos.</p>
          {difference !== 0 && <SelectField label={difference > 0 ? "Entra a" : "Sale de"} name="account" options={accounts} defaultValue={advance.account.code} hint="Por defecto, la misma caja de la que salió el viático." />}
          <TextArea label="Nota (opcional)" name="note" rows={2} maxLength={300} />
          <ErrorLine message={state.message} />
        </>
      )}
    </PanelAction>
  );
}

export function VoidAdvanceAction({ advance }: { advance: CashAdvanceDetail }) {
  return (
    <PanelAction label="Anular" icon={<Ban size={15} />} variant="ghost" size="sm" formId={`viatico-anular-${advance.id}`} title="Anular viático" description={`${advance.guide} · ${formatMoney(advance.amount, advance.currency)}`} submitLabel="Anular viático" action={voidAdvance.bind(null, advance.id)} initial={initial} successToast="Viático anulado.">
      {(state) => (
        <>
          <p className="rounded-tile bg-surface-2 px-3.5 py-3 text-[13px] text-fg-2">Solo si el efectivo no llegó a salir o volvió completo. El egreso de Tesorería queda anulado y el saldo de la caja se repone.</p>
          <TextArea label="Motivo" name="reason" rows={2} required minLength={5} maxLength={300} placeholder="Se canceló el servicio antes de entregar el dinero" />
          <ErrorLine message={state.message} />
        </>
      )}
    </PanelAction>
  );
}

export function EditAdvanceAction({ advance }: { advance: CashAdvanceDetail }) {
  return (
    <PanelAction label="Editar" icon={<Pencil size={15} />} variant="ghost" size="sm" formId={`viatico-editar-${advance.id}`} title="Editar viático" description="El monto entregado no cambia: si hace falta más efectivo, entrega otro viático." submitLabel="Guardar" action={updateAdvance.bind(null, advance.id)} initial={initial} successToast="Viático guardado.">
      {(state) => (
        <>
          <TextField label="Para qué es" name="purpose" required minLength={3} maxLength={200} defaultValue={advance.purpose} />
          <div className="grid grid-cols-2 gap-3">
            <DateField label="Fecha del servicio" name="service_date" defaultValue={advance.date} />
            <TextField label="Costo previsto en efectivo" name="expected_amount" type="number" inputMode="decimal" min={0} step="0.01" defaultValue={advance.expected_amount ?? ""} />
          </div>
          <TextArea label="Nota" name="note" rows={2} maxLength={300} defaultValue={advance.note ?? ""} />
          <ErrorLine message={state.message} />
        </>
      )}
    </PanelAction>
  );
}

export function ExpenseList({ advance }: { advance: CashAdvanceDetail }) {
  if (advance.expenses.length === 0) return <p className="py-4 text-center text-[13px] text-fg-3">Todavía no hay gastos. El guía puede registrarlos desde la app, con foto y sin conexión.</p>;
  return (
    <ul className="grid gap-2">
      {advance.expenses.map((expense) => (
        <li key={expense.id} className="lift flex items-center gap-3 rounded-tile border border-line bg-surface px-3.5 py-2.5">
          <span className="min-w-0 flex-1">
            <b className="block truncate text-[13px] font-semibold">{expense.category}{expense.description ? ` · ${expense.description}` : ""}</b>
            <span className="flex flex-wrap items-center gap-x-2 text-[12px] text-fg-3">
              {formatDate(expense.spent_on)}
              {expense.receipt_label && <span>{expense.receipt_label}{expense.series_number ? ` ${expense.series_number}` : ""}</span>}
              {expense.supplier_name && <span>{expense.supplier_name}</span>}
              {expense.source === "app" && <span className="inline-flex items-center gap-1"><Smartphone size={12} />App{expense.captured_at ? ` ${formatDateTime(expense.captured_at, false)}` : ""}</span>}
              {expense.offline && <span className="inline-flex items-center gap-1"><WifiOff size={12} />Sin conexión</span>}
              {expense.by && <span>{expense.by}</span>}
            </span>
          </span>
          {expense.evidence && (
            <a href={`/operaciones/evidencias/${expense.evidence.id}`} target="_blank" rel="noreferrer" title={expense.evidence.name} className="grid h-8 w-8 place-items-center rounded-lg text-accent transition-colors hover:bg-surface-2">
              <Paperclip size={15} />
            </a>
          )}
          <b className="flex-none text-[13.5px] font-semibold">{formatMoney(expense.amount, advance.currency)}</b>
          {advance.open && advance.can.expenses && <ExpenseRemoveAction advance={advance} expense={expense} />}
        </li>
      ))}
    </ul>
  );
}

export function MovementList({ advance }: { advance: CashAdvanceDetail }) {
  return (
    <ul className="grid gap-1.5">
      {advance.movements.map((movement) => (
        <li key={movement.code} className={cn("flex items-center gap-3 rounded-xl bg-surface-2 px-3 py-2 text-[12.5px]", movement.voided && "opacity-60")}>
          {movement.direction === "out" ? <HandCoins size={15} className="text-warn" /> : <Undo2 size={15} className="text-ok" />}
          <span className="min-w-0 flex-1">
            <b className="block font-semibold">{movement.type_label}{movement.voided ? " · anulado" : ""}</b>
            <span className="text-fg-3">{movement.code} · {movement.account} · {formatDate(movement.date)}</span>
          </span>
          <b className={cn("font-semibold", movement.direction === "out" ? "text-fg" : "text-ok", movement.voided && "line-through")}>{movement.direction === "out" ? "−" : "+"}{formatMoney(movement.amount, movement.currency)}</b>
        </li>
      ))}
    </ul>
  );
}

export function AdvanceInfo() {
  return <InfoTip>El guía recibe efectivo para pagar en destino. Registra sus gastos con comprobante (desde aquí o desde la app) y, al cerrar, devuelve el vuelto o se le reembolsa lo que puso. Solo la entrega, el vuelto y el reembolso son movimientos de Tesorería; los gastos se suman al costo de la reserva en Rentabilidad.</InfoTip>;
}
