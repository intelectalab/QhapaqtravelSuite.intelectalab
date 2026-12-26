"use client";

import { AlertTriangle, ArrowRightLeft, BookOpen, CircleCheck, Ban, Globe2, Info, KeyRound, Link2, Pause, Play, Plus, Power, RefreshCw, Share2, Ticket, XCircle } from "lucide-react";
import { useActionState, useState, type ReactNode } from "react";
import { convertOtaBooking, markCancelledInOta, otaConnectionStep, regenerateOtaToken, saveOtaConnection, saveOtaMapping, type OtaConnectionResult } from "@/app/(backoffice)/canales/ota/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowIcon } from "@/components/table/RowActions";
import { Button } from "@/components/ui/Button";
import { EmptyState } from "@/components/ui/EmptyState";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SidePanel } from "@/components/ui/SidePanel";
import { SwitchField } from "@/components/ui/SwitchField";
import { Tabs } from "@/components/ui/Tabs";
import { TextField } from "@/components/ui/TextField";
import { TintTile } from "@/components/ui/Tinted";
import { cn } from "@/lib/cn";
import { formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { labelOptions, otaConversionNote, type OtaBooking, type OtaConnection, type OtaMapping, type OtaOverview, type Option } from "@/lib/growth";
import type { StepResult } from "@/lib/server/resource";
import { toneStyle } from "@/lib/tone";
import { CodeSnippet } from "@/features/channels/ChannelUi";
import { KpiRow, PlanNotice, StatusPill } from "./GrowthUi";

const initial: StepResult = { message: null, done: false };
const connectionInitial: OtaConnectionResult = { message: null, done: false, token: null };

function TokenPanel({ token, onClose }: { token: string | null; onClose: () => void }) {
  return (
    <SidePanel
      open={token !== null}
      onOpenChange={(open) => !open && onClose()}
      title="Token de acceso para Civitatis"
      description="Entrégalo a tu Destination Manager de Civitatis junto con la dirección de la conexión. Se muestra solo esta vez: si lo pierdes, emite uno nuevo y el anterior deja de funcionar."
      footer={<Button variant="primary" onClick={onClose}>Ya lo copié</Button>}
    >
      {token && <CodeSnippet code={token} />}
    </SidePanel>
  );
}

function GuidePanel({ connection }: { connection: OtaConnection }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <Button size="sm" variant="ghost" icon={<BookOpen size={14} />} onClick={() => setOpen(true)}>Cómo conectar</Button>
      <SidePanel open={open} onOpenChange={setOpen} title={`Conectar ${connection.ota_label}`} description={connection.guide.protocol}>
        <div className="grid gap-4 text-[13px]">
          <div>
            <span className="mb-1.5 block font-semibold">Dirección de la conexión</span>
            <CodeSnippet code={connection.guide.endpoint} />
          </div>
          {connection.ota === "getyourguide" && (
            <div>
              <span className="mb-1.5 block font-semibold">Identificador de proveedor en GetYourGuide</span>
              <CodeSnippet code={connection.public_token} />
            </div>
          )}
          <ol className="grid gap-2">
            {connection.guide.steps.map((step, index) => (
              <li key={step} className="flex items-start gap-3 rounded-xl border border-line px-3.5 py-2.5">
                <span className="grid size-6 flex-none place-items-center rounded-lg bg-surface-2 text-[12px] font-bold">{index + 1}</span>
                <span className="text-fg-2">{step}</span>
              </li>
            ))}
          </ol>
          <p className="text-[12px] text-fg-3">{connection.last_inbound_at ? `La OTA consultó por última vez el ${formatDateTime(connection.last_inbound_at)}.` : "La OTA todavía no ha consultado esta conexión."}</p>
        </div>
      </SidePanel>
    </>
  );
}

function RegenerateToken({ connection, onToken }: { connection: OtaConnection; onToken: (token: string) => void }) {
  return (
    <PanelAction<OtaConnectionResult>
      label="Emitir token nuevo"
      formId={`token-${connection.code}`}
      title="Emitir un token nuevo"
      description="El token actual deja de funcionar al instante: Civitatis no podrá consultar ni reservar hasta que le entregues el nuevo."
      submitLabel="Emitir token"
      action={regenerateOtaToken}
      initial={connectionInitial}
      successToast={false}
      onDone={(state) => state.token && onToken(state.token)}
      trigger={(open) => <Button size="sm" variant="ghost" icon={<KeyRound size={14} />} onClick={open}>Nuevo token</Button>}
    >
      {() => (
        <>
          <input type="hidden" name="code" value={connection.code} />
          <input type="hidden" name="lock_version" value={connection.lock_version} />
        </>
      )}
    </PanelAction>
  );
}

export interface MappingSet {
  code: string;
  mappings: OtaMapping[];
  products: (Option & { mapped: boolean })[];
}

function ConnectionForm({ overview, connection, onToken }: { overview: OtaOverview; connection?: OtaConnection; onToken: (token: string) => void }) {
  const [sync, setSync] = useState(connection?.sync_availability ?? true);
  const firstReady = overview.otas.find((ota) => ota.ready)?.value ?? "otro";
  const [ota, setOta] = useState(connection?.ota ?? firstReady);
  const channel = overview.otas.find((item) => item.value === ota);
  return (
    <PanelAction<OtaConnectionResult>
      label="Conectar OTA"
      icon={<Plus size={16} strokeWidth={2.4} />}
      variant={connection ? "ghost" : "primary"}
      size={connection ? "sm" : "md"}
      formId={connection ? `ota-${connection.code}` : "ota-nueva"}
      title={connection ? `Editar ${connection.name}` : "Conectar una OTA"}
      description={channel?.real ? channel.activation ?? undefined : "La clave se guarda cifrada y se verifica con la OTA. Nunca se muestra de nuevo."}
      submitLabel={connection ? "Guardar cambios" : "Conectar y verificar"}
      action={saveOtaConnection}
      initial={connectionInitial}
      onDone={(state) => state.token && onToken(state.token)}
      testId={connection ? undefined : "ota-create"}
      trigger={connection ? (open) => <Button size="sm" variant="ghost" onClick={open}>Editar</Button> : undefined}
    >
      {() => (
        <>
          {connection && <input type="hidden" name="code" value={connection.code} />}
          {connection && <input type="hidden" name="lock_version" value={connection.lock_version} />}
          <input type="hidden" name="sync_availability" value={sync ? "1" : "0"} />
          {!connection && (
            <SelectField
              label="OTA"
              name="ota"
              value={ota}
              onChange={setOta}
              options={overview.otas.map((item) => ({ value: item.value, label: item.label, disabled: !item.ready, hint: item.ready ? item.protocol ?? undefined : item.state_label }))}
              hint={channel && !channel.ready ? "La plataforma todavía no activa esta OTA." : undefined}
            />
          )}
          <TextField label="Nombre" name="name" required minLength={3} maxLength={120} defaultValue={connection?.name} icon={<Share2 size={17} />} />
          {(channel?.needs_account || !channel?.real) && <TextField label={channel?.account_label ?? "Cuenta de proveedor"} name="account_ref" required={channel?.needs_account} maxLength={120} defaultValue={connection?.account_ref ?? undefined} hint="El código de proveedor que te asignó la OTA." />}
          {(channel?.needs_key ?? true) && <TextField label={connection ? `Nueva ${(channel?.key_label ?? "clave de la API").toLowerCase()}` : channel?.key_label ?? "Clave de la API"} name="api_key" required={!connection} minLength={8} maxLength={500} revealable icon={<KeyRound size={17} />} hint={connection ? "Déjala vacía para conservar la actual." : "Se guarda cifrada y se verifica con la OTA."} />}
          {channel?.issues_token && !connection && <p className="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">Al conectar se emite un token de acceso para Civitatis. Se muestra una sola vez.</p>}
          <div className="grid grid-cols-2 gap-3">
            <TextField label="Comisión de la OTA (%)" name="commission_pct" type="number" step="0.01" min={0} max={60} defaultValue={connection?.commission_pct ?? "20"} />
            <TextField label="Margen sobre la tarifa (%)" name="markup_pct" type="number" step="0.01" min={-20} max={100} defaultValue={connection?.markup_pct ?? "0"} />
          </div>
          <SelectField label="Cliente para las reservas de la OTA" name="client_id" searchable clearable options={overview.clients ?? []} defaultValue={connection?.client?.code} placeholder="Sin cliente por defecto" hint="Las OTAs no envían el documento del viajero. Con un cliente (por ejemplo la propia OTA) la reserva se crea sola; sin él queda por convertir." />
          <TextField label="Tolerancia al conciliar la liquidación" name="settlement_tolerance" type="number" step="0.01" min={0} max={100} defaultValue={connection?.settlement_tolerance ?? "0.50"} hint="Diferencia máxima, en la moneda de la liquidación, que se acepta como coincidencia por redondeo." />
          <SwitchField label="Publicar disponibilidad" name="sync_switch" checked={sync} onCheckedChange={setSync} hint="Cada venta o cancelación en cualquier canal actualiza la OTA al momento, y cada 30 minutos se republica todo." />
        </>
      )}
    </PanelAction>
  );
}

function StepButton({ connection, step, label, icon, disabled }: { connection: OtaConnection; step: string; label: string; icon: ReactNode; disabled?: boolean }) {
  const [state, run, pending] = useActionState(otaConnectionStep, initial);
  return (
    <form action={run} className="contents">
      <input type="hidden" name="code" value={connection.code} />
      <input type="hidden" name="lock_version" value={connection.lock_version} />
      <input type="hidden" name="step" value={step} />
      <Button type="submit" size="sm" variant="secondary" icon={icon} disabled={pending || disabled} title={state.message ?? undefined}>
        {pending ? "Un momento…" : label}
      </Button>
      {state.message && <p className="basis-full text-[12px] text-bad">{state.message}</p>}
    </form>
  );
}

function MappingForm({ connection, set, overview }: { connection: OtaConnection; set: MappingSet | undefined; overview: OtaOverview }) {
  const [mode, setMode] = useState("markup");
  const [stopSale, setStopSale] = useState(false);
  return (
    <PanelAction<StepResult>
      label="Mapear productos"
      formId={`mapeo-${connection.code}`}
      title={`Mapeo de productos · ${connection.name}`}
      description="Une cada producto del catálogo con su código en la OTA y define cómo se calcula el precio."
      submitLabel="Guardar mapeo"
      action={saveOtaMapping}
      initial={initial}
      trigger={(open) => <Button size="sm" variant="secondary" icon={<Link2 size={14} />} onClick={open} disabled={connection.status === "desconectado"}>Mapear</Button>}
    >
      {() => (
        <>
          <input type="hidden" name="code" value={connection.code} />
          <ul className="grid gap-2">
            {(set?.mappings ?? []).length === 0 && <li className="text-[13px] text-fg-3">Aún no hay productos mapeados.</li>}
            {(set?.mappings ?? []).map((mapping) => (
              <li key={mapping.product.code} className="flex items-center justify-between gap-3 rounded-xl border border-line px-3.5 py-2.5 text-[13px]">
                <span className="min-w-0">
                  <span className="block truncate font-semibold">{mapping.product.name}</span>
                  <span className="block font-mono text-[11.5px] text-fg-3">{mapping.ota_product_ref}{mapping.ota_option_ref ? ` · ${mapping.ota_option_ref}` : ""} · {mapping.price_mode_label}{mapping.allotment !== null ? ` · cupo ${mapping.allotment}` : ""}{mapping.stop_sale ? " · venta cerrada" : ""}</span>
                  {mapping.last_error && <span className="block text-[11.5px] text-bad">{mapping.last_error}</span>}
                </span>
                <StatusPill status={mapping.status} label={mapping.status_label} />
              </li>
            ))}
          </ul>
          <p className="border-t border-line pt-3 text-[13px] font-semibold">Agregar o actualizar un mapeo</p>
          <SelectField label="Producto del catálogo" name="product" searchable options={(set?.products ?? []).map((product) => ({ value: product.value, label: product.label, hint: product.mapped ? "Ya mapeado: se actualiza" : undefined }))} placeholder="Elegir producto" />
          {connection.ota === "getyourguide" ? (
            <p className="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">GetYourGuide recibe un código propio por producto: aparece en la lista al guardar y lo pegas en Supplier Administration.</p>
          ) : (
            <div className="grid grid-cols-2 gap-3">
              <TextField label="Código en la OTA" name="ota_product_ref" required={!["viator", "civitatis"].includes(connection.ota)} maxLength={120} hint={connection.ota === "civitatis" ? "Vacío: Civitatis ve el código del catálogo." : undefined} />
              <TextField label="Opción (si aplica)" name="ota_option_ref" maxLength={120} />
            </div>
          )}
          <SelectField label="Precio para la OTA" name="price_mode" options={labelOptions(overview.catalogs.price_modes)} value={mode} onChange={setMode} />
          {mode === "fijo" && <TextField label="Precio fijo" name="fixed_price" type="number" step="0.01" min={0} required />}
          <TextField label="Cupo para esta OTA" name="allotment" type="number" min={0} max={5000} hint="Plazas máximas por salida que ve la OTA. Vacío: toda la disponibilidad real." />
          <SwitchField label="Cerrar la venta en esta OTA" name="stop_sale_switch" checked={stopSale} onCheckedChange={setStopSale} hint="La OTA ve el producto sin cupo hasta que lo reabras. No afecta a los demás canales." />
          <input type="hidden" name="stop_sale" value={stopSale ? "1" : "0"} />
          <SelectField label="Estado" name="status" options={labelOptions(overview.catalogs.mapping_statuses)} defaultValue="pendiente" />
        </>
      )}
    </PanelAction>
  );
}

function ConnectionCard({ connection, overview, set, index, onToken }: { connection: OtaConnection; overview: OtaOverview; set: MappingSet | undefined; index: number; onToken: (token: string) => void }) {
  const off = connection.status === "desconectado";
  return (
    <li style={{ ...toneStyle(connection.status === "error" ? "bad" : connection.status === "conectado" ? "t1" : "mute"), animationDelay: `${index * 60}ms` }} className={cn("lift flex animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] flex-col gap-3 rounded-tile border border-line bg-surface p-4", off && "bg-surface-2/40")}>
      <div className="flex items-start gap-3">
        <span className="grid h-10 w-10 flex-none place-items-center rounded-xl bg-[color-mix(in_srgb,var(--tint)_14%,transparent)] text-[var(--tint)]">
          <Globe2 size={19} />
        </span>
        <div className="min-w-0 flex-1">
          <div className="flex items-start justify-between gap-2">
            <p className="font-semibold leading-snug">{connection.name}</p>
            <StatusPill status={connection.status} label={connection.status_label} />
          </div>
          <p className="mt-0.5 text-[12.5px] text-fg-3">
            {connection.ota_label} · <span className="font-mono">{connection.code}</span>
            {connection.account_ref ? ` · ${connection.account_ref}` : ""}
          </p>
        </div>
      </div>
      <dl className="grid grid-cols-3 gap-2 text-center">
        {[
          { label: "Productos", value: `${connection.mappings.active}/${connection.mappings.total}` },
          { label: "Reservas", value: connection.bookings.total },
          { label: "Comisión", value: `${Number(connection.commission_pct)} %` },
        ].map((item) => (
          <div key={item.label} className="rounded-xl bg-surface-2 px-2 py-2">
            <dt className="text-[11px] text-fg-3">{item.label}</dt>
            <dd className="text-[15px] font-bold">{item.value}</dd>
          </div>
        ))}
      </dl>
      {connection.last_error && (
        <p className="flex items-start gap-1.5 rounded-lg bg-[color-mix(in_srgb,var(--bad)_8%,var(--surface))] px-3 py-2 text-[12.5px] text-bad">
          <AlertTriangle size={14} className="mt-0.5 flex-none" />
          {connection.last_error}
        </p>
      )}
      <p className="text-[12px] text-fg-3">
        {connection.last_sync_at ? `Última sincronización ${formatDateTime(connection.last_sync_at)}` : "Aún sin sincronizar"}
        {connection.client ? ` · Reservas a nombre de ${connection.client.name}` : ""}
      </p>
      {!connection.ready && <p className="rounded-lg bg-surface-2 px-3 py-2 text-[12.5px] text-fg-2">Sin configurar en la plataforma: la OTA no puede consultar ni reservar hasta que se active.</p>}
      {!off && (
        <div className="mt-auto flex flex-wrap items-center gap-2 border-t border-line pt-3">
          <StepButton connection={connection} step="sync" label="Sincronizar" icon={<RefreshCw size={14} />} disabled={!["conectado", "error"].includes(connection.status)} />
          {connection.status === "conectado" && <StepButton connection={connection} step="pausar" label="Pausar" icon={<Pause size={14} />} />}
          {connection.status === "pausado" && <StepButton connection={connection} step="reanudar" label="Reanudar" icon={<Play size={14} />} />}
          <MappingForm connection={connection} set={set} overview={overview} />
          <GuidePanel connection={connection} />
          {connection.ota === "civitatis" && <RegenerateToken connection={connection} onToken={onToken} />}
          <ConnectionForm overview={overview} connection={connection} onToken={onToken} />
          <StepButton connection={connection} step="desconectar" label="Desconectar" icon={<Power size={14} />} />
        </div>
      )}
    </li>
  );
}

function ConvertForm({ booking, clients }: { booking: OtaBooking; clients: Option[] }) {
  const currency = booking.currency ?? "USD";
  const amounts = [
    { label: "Venta en la OTA", value: booking.sale_amount, tone: "text-fg-2" },
    { label: `Comisión (${Number(booking.commission_pct)} %)`, value: booking.commission_amount, tone: "text-bad" },
    { label: "Neto que recibes", value: booking.payout_amount, tone: "text-ok" },
  ];
  return (
    <PanelAction<StepResult>
      label="Convertir"
      formId={`convertir-${booking.id}`}
      title={`Convertir ${booking.ota_booking_ref}`}
      description="Crea la reserva confirmada por el neto de la OTA y toma el cupo de la salida. Si ya no hay cupo, queda rechazada con el motivo."
      submitLabel="Crear reserva"
      action={convertOtaBooking}
      initial={initial}
      successToast={(state) => (state.message ? `Reserva ${state.message} creada.` : "Reserva creada.")}
      trigger={(open) => <Button size="sm" variant="secondary" icon={<ArrowRightLeft size={14} />} onClick={open}>Convertir</Button>}
    >
      {() => (
        <>
          <input type="hidden" name="id" value={booking.id} />
          <div className="rounded-xl border border-line px-3.5 py-3 text-[13px]">
            <p className="font-semibold">{booking.product?.name ?? "Sin mapeo"}</p>
            <p className="mt-0.5 text-fg-3">
              {booking.connection.ota_label} · {booking.travel_date ? formatDate(booking.travel_date) : "Sin fecha"}
              {booking.pax ? ` · ${booking.pax} pasajeros` : ""}
            </p>
          </div>
          <dl className="grid grid-cols-3 gap-2 text-center">
            {amounts.map((item) => (
              <div key={item.label} className="lift rounded-xl bg-surface-2 px-2 py-2.5">
                <dt className="text-[11px] text-fg-3">{item.label}</dt>
                <dd className={cn("text-[14px] font-bold", item.tone)}>{item.value ? formatMoney(item.value, currency) : "—"}</dd>
              </div>
            ))}
          </dl>
          <SelectField label="Cliente" name="client_id" options={clients} placeholder="Elegir cliente de tu cartera" searchable defaultValue={booking.customer?.client?.code} hint={otaConversionNote(booking)} />
          {booking.error && booking.status !== "recibida" && (
            <p className="flex items-start gap-1.5 rounded-lg bg-surface-2 px-3 py-2 text-[12.5px] text-fg-2">
              <Info size={14} className="mt-0.5 flex-none" />
              {booking.error}
            </p>
          )}
        </>
      )}
    </PanelAction>
  );
}

function CancelledInOta({ booking }: { booking: OtaBooking }) {
  return (
    <PanelAction<StepResult>
      label="Ya la cancelé"
      formId={`cancelada-${booking.id}`}
      title={`Cancelar ${booking.ota_booking_ref} en ${booking.connection.ota_label}`}
      description={booking.ota_cancel_note ?? undefined}
      submitLabel="Ya la cancelé en la OTA"
      action={markCancelledInOta}
      initial={initial}
      successToast="Cancelación registrada."
      trigger={(open) => <Button size="sm" variant="secondary" icon={<Ban size={14} />} onClick={open}>Ya la cancelé</Button>}
    >
      {() => (
        <>
          <input type="hidden" name="id" value={booking.id} />
          <p className="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">Confírmalo solo cuando la OTA muestre la reserva cancelada en su extranet. Queda registrado en la auditoría.</p>
        </>
      )}
    </PanelAction>
  );
}

function BookingsTable({ bookings, overview }: { bookings: OtaBooking[]; overview: OtaOverview }) {
  return (
    <DataTable
      screen="canales-ota-reservas"
      rows={bookings}
      getKey={(booking) => booking.id}
      entityLabel="reservas recibidas"
      searchText={(booking) => `${booking.ota_booking_ref} ${booking.product?.name ?? ""} ${booking.reservation ?? ""}`}
      searchPlaceholder="Buscar por referencia o producto"
      metrics={[
        { id: "recibida", label: "Por convertir", icon: <ArrowRightLeft size={18} />, matches: (booking) => booking.status === "recibida", info: <p>Reservas que envió la OTA y todavía no son reserva de la agencia, por ejemplo porque falta el cliente.</p> },
        { id: "confirmada", label: "Confirmadas", icon: <CircleCheck size={18} />, matches: (booking) => booking.status === "confirmada", info: <p>Reservas de OTA ya convertidas en reserva de la agencia.</p> },
        { id: "rechazada", label: "Rechazadas o con error", icon: <XCircle size={18} />, matches: (booking) => booking.status === "rechazada" || booking.status === "error", info: <p>Reservas de OTA rechazadas por falta de cupo o que fallaron al convertirse.</p> },
        { id: "cancelar", label: "Cancelar en la OTA", icon: <Ban size={18} />, matches: (booking) => booking.ota_cancel_status === "pendiente", info: <p>Reservas canceladas en el sistema que la OTA aún muestra activas. Ninguna de estas OTAs permite cancelar por API: cancélalas en su extranet y márcalas aquí. El cupo ya se liberó.</p> },
      ]}
      filters={[
        { id: "status", label: "Estado", options: labelOptions(overview.catalogs.booking_statuses), value: (booking) => booking.status },
        { id: "connection", label: "Conexión", options: overview.connections.map((connection) => ({ value: connection.code, label: connection.name })), value: (booking) => booking.connection.code },
      ]}
      sorts={[{ id: "received", label: "Recibida", type: "date", value: (booking) => booking.received_at }]}
      emptyTitle="Aún no llegan reservas de las OTAs"
      columns={[
        { id: "ref", header: "Referencia", mobile: "title", cell: (booking) => <div><p className="font-mono font-semibold">{booking.ota_booking_ref}</p><p className="text-[12px] text-fg-3">{booking.connection.ota_label}</p></div> },
        { id: "product", header: "Producto", cell: (booking) => <span className="text-[13px]">{booking.product?.name ?? "Sin mapeo"}</span> },
        { id: "travel", header: "Viaje", cell: (booking) => <span className="text-[13px] text-fg-2">{booking.travel_date ? formatDate(booking.travel_date) : "—"}{booking.pax ? ` · ${booking.pax} pasajeros` : ""}</span> },
        { id: "amount", header: "Monto", align: "right", cell: (booking) => (booking.gross_amount ? <span className="text-[13px] font-semibold">{formatMoney(booking.gross_amount, booking.currency ?? "USD")}</span> : <span className="text-fg-3">—</span>) },
        {
          id: "status",
          header: "Estado",
          cell: (booking) => (
            <div>
              <StatusPill status={booking.status} label={booking.status_label} />
              {booking.ota_cancel_label && (
                <p className="mt-1 flex items-center gap-1 text-[11.5px] text-fg-2">
                  {booking.ota_cancel_label}
                  {booking.ota_cancel_note && <InfoTip>{booking.ota_cancel_note}</InfoTip>}
                </p>
              )}
              {booking.error && <p className="mt-1 max-w-[240px] truncate text-[11.5px] text-bad" title={booking.error}>{booking.error}</p>}
            </div>
          ),
        },
        {
          id: "reservation",
          header: "Reserva",
          align: "right",
          cell: (booking) => (
            <div className="flex items-center justify-end gap-2">
              {booking.ota_cancel_status === "pendiente" && <CancelledInOta booking={booking} />}
              {booking.reservation ? <RowIcon tone="view" label={`Ver ${booking.reservation}`} href={`/reservas/${booking.reservation}`} /> : booking.convertible && overview.enabled ? <ConvertForm booking={booking} clients={overview.clients ?? []} /> : <span className="text-fg-3">—</span>}
            </div>
          ),
        },
      ]}
    />
  );
}

export function OtaBoard({ overview, bookings, mappings }: { overview: OtaOverview; bookings: OtaBooking[]; mappings: MappingSet[] }) {
  const { kpis } = overview;
  const [token, setToken] = useState<string | null>(null);
  return (
    <>
      <PlanNotice enabled={overview.enabled} feature="La conexión con OTAs" />
      <TokenPanel token={token} onClose={() => setToken(null)} />
      <section className="overflow-hidden rounded-card border border-line bg-surface shadow-card">
        <Tabs
          tabs={[
            {
              id: "conexiones",
              label: "Conexiones",
              count: overview.connections.length,
              content: (
                <>
                  <KpiRow>
                    <TintTile icon={Share2} label="OTAs conectadas" value={kpis.connected} note={`de ${overview.connections.length} conexiones`} info={<p>Conexiones con la clave verificada que publican disponibilidad y reciben reservas.</p>} />
                    <TintTile icon={Link2} label="Productos publicados" value={kpis.mapped} info={<p>Mapeos activos: productos del catálogo enlazados con su código en alguna OTA.</p>} />
                    <TintTile icon={Ticket} label="Reservas en 30 días" value={kpis.bookings_30} info={<p>Reservas que enviaron las OTAs en los últimos 30 días, confirmadas o no.</p>} />
                    <TintTile icon={AlertTriangle} label="Por atender" value={kpis.errors + kpis.pending_cancellations} note={`${kpis.errors} con error · ${kpis.pending_cancellations} por cancelar en la OTA`} info={<p>Conexiones con error de sincronización y reservas rechazadas o con error en 30 días, más las reservas canceladas aquí que falta cancelar en la extranet de la OTA.</p>} />
                  </KpiRow>
                  <div className="mb-4 flex justify-end">
                    <ConnectionForm overview={overview} onToken={setToken} />
                  </div>
                  {overview.connections.length === 0 ? (
                    <EmptyState icon={<Share2 size={22} />} title="Aún no hay OTAs conectadas" description="Conecta Viator, GetYourGuide o Civitatis por su API de proveedor, u otra OTA por eventos firmados." />
                  ) : (
                    <ul className="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
                      {overview.connections.map((connection, index) => (
                        <ConnectionCard key={connection.code} connection={connection} overview={overview} set={mappings.find((set) => set.code === connection.code)} index={index} onToken={setToken} />
                      ))}
                    </ul>
                  )}
                </>
              ),
            },
            { id: "reservas", label: "Reservas recibidas", count: bookings.length, content: <BookingsTable bookings={bookings} overview={overview} /> },
          ]}
        />
      </section>
    </>
  );
}
