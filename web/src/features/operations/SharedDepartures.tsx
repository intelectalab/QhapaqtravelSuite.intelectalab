"use client";

import { ArrowLeftRight, Bus, CalendarDays, Pencil, Scissors, Truck, UserCheck, UserMinus, Users, UserRoundX } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, useTransition, type ReactNode } from "react";
import { previewSharedDeparture } from "@/app/(backoffice)/operaciones/salidas-compartidas/preview";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { Badge, StatusBadge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { formatDate } from "@/lib/format";
import { todayIso } from "@/lib/date-field";
import { driverOptions, type ResourceOptions } from "@/lib/operations";
import { SHARED_LIVE, SHARED_MOVABLE, seatsLabel, sharedHref, type SharedDepartureDetail, type SharedDepartureList, type SharedDepartureMember, type SharedDeparturePreview, type SharedDepartureRow } from "@/lib/shared-departures";
import { Meter, TimeSlot } from "./OpsBits";
import { PreviewList, QuickError, useQuickStep } from "./OrderActions";
import { ConfirmNote, OpsStep, ToggleChips } from "./OpsStep";

const KIND: Record<string, string> = { tour: "Tour", traslado: "Traslado" };

const RESOURCE_LABEL: Record<SharedDepartureRow["resource_status"], string> = { pendiente: "Sin recursos", asignada: "Asignada", confirmada: "Confirmada" };

const RESOURCE_TONE: Record<SharedDepartureRow["resource_status"], "warn" | "info" | "ok"> = { pendiente: "warn", asignada: "info", confirmada: "ok" };

type Picked = { guide_id: string; driver_id: string; vehicle_id: string };

const live = (row: Pick<SharedDepartureRow, "status">) => SHARED_LIVE.includes(row.status);

const when = (row: Pick<SharedDepartureRow, "date" | "time">) => `${formatDate(row.date)}${row.time ? ` ${row.time}` : ""}`;

function Seats({ row }: { row: SharedDepartureRow }) {
  if (row.capacity === null) return <span className="text-[13px]">{row.seats_taken === 1 ? "1 pasajero" : `${row.seats_taken} pasajeros`}</span>;
  return <Meter value={row.seats_taken} total={row.capacity} tone={row.over_capacity ? "bad" : row.below_min ? "warn" : "ok"} label={row.over_capacity ? `${row.seats_taken - row.capacity} sobre el aforo del vehículo` : row.below_min ? `Mínimo ${row.min_pax} pasajeros` : seatsLabel(row)} />;
}

export function SharedDeparturesTable({ data }: { data: SharedDepartureList }) {
  const { items, today, kpis } = data;
  const upcoming = (row: SharedDepartureRow) => row.date >= today && live(row);

  const columns: Column<SharedDepartureRow>[] = [
    {
      id: "departure",
      header: "Salida",
      mobile: "title",
      cell: (row) => (
        <div className="min-w-0">
          <Link href={sharedHref(row.code)} className="font-semibold hover:underline">
            {row.label}
          </Link>
          <small className="block text-xs text-fg-3">
            {row.code} · {KIND[row.kind] ?? row.kind}
            {row.language_label ? ` · ${row.language_label}` : ""}
          </small>
        </div>
      ),
    },
    {
      id: "when",
      header: "Fecha",
      cell: (row) => (
        <span className="flex items-center gap-2">
          <TimeSlot time={row.time} />
          <span className="text-[13px]">{formatDate(row.date)}</span>
        </span>
      ),
    },
    { id: "seats", header: "Pasajeros", cell: (row) => <Seats row={row} /> },
    { id: "reservations", header: "Reservas", wideOnly: true, cell: (row) => <span className="text-[13px]">{row.reservations === 1 ? "1 reserva" : `${row.reservations} reservas`}</span> },
    {
      id: "resources",
      header: "Recursos",
      wideOnly: true,
      cell: (row) =>
        row.guide || row.driver || row.vehicle ? (
          <span className="text-[13px]">
            {row.guide?.name ?? "Sin guía"}
            <span className="block text-xs text-fg-3">{[row.driver?.name, row.vehicle?.name].filter(Boolean).join(" · ") || "Sin conductor ni vehículo"}</span>
          </span>
        ) : (
          <span className="text-[12.5px] text-fg-3">Sin recursos</span>
        ),
    },
    {
      id: "status",
      header: "Estado",
      cell: (row) => (
        <span className="flex flex-wrap items-center gap-1.5">
          <StatusBadge status={row.status} label={row.status_label} />
          {live(row) && <Badge tone={RESOURCE_TONE[row.resource_status]}>{RESOURCE_LABEL[row.resource_status]}</Badge>}
        </span>
      ),
    },
    {
      id: "actions",
      header: "",
      mobile: "hidden",
      align: "right",
      cell: (row) => (
        <RowActions>
          <RowIcon tone="view" label="Ver salida" href={sharedHref(row.code)} />
        </RowActions>
      ),
    },
  ];

  const metrics: MetricFilter<SharedDepartureRow>[] = [
    { id: "today", label: "Salidas hoy", icon: <CalendarDays size={19} />, display: kpis.today, info: <p>Salidas compartidas con fecha de hoy, sin contar las canceladas.</p>, matches: (row) => row.date === today },
    { id: "pending", label: "Sin recursos", icon: <UserRoundX size={19} />, display: kpis.without_resources, note: "Falta guía, conductor o vehículo", info: <p>Salidas abiertas o cerradas desde hoy con alguna reserva todavía sin recursos.</p>, matches: (row) => upcoming(row) && row.resource_status === "pendiente" },
    { id: "over", label: "Sobre el aforo", icon: <Bus size={19} />, display: kpis.over_capacity, note: "Divide o cambia de vehículo", info: <p>Salidas desde hoy con más pasajeros que asientos en el vehículo asignado. Se avisa, no se bloquea.</p>, matches: (row) => upcoming(row) && row.over_capacity },
    { id: "below", label: "Bajo el mínimo", icon: <Users size={19} />, display: kpis.below_min, info: <p>Salidas desde hoy que todavía no llegan al mínimo de pasajeros del producto. El aviso al equipo sale antes de la hora de corte de Configuración.</p>, matches: (row) => upcoming(row) && row.below_min },
  ];

  const filters: FilterConfig<SharedDepartureRow>[] = [
    { id: "status", label: "Estado", options: [...new Map(items.map((row) => [row.status, row.status_label])).entries()].map(([value, label]) => ({ value, label })), value: (row) => row.status },
    { id: "kind", label: "Tipo", options: [...new Set(items.map((row) => row.kind))].map((value) => ({ value, label: KIND[value] ?? value })), value: (row) => row.kind },
    { id: "product", label: "Producto", options: [...new Map(items.map((row) => [row.product.code, row.product.name])).entries()].map(([value, label]) => ({ value, label })), value: (row) => row.product.code },
  ];

  const sorts: SortOption<SharedDepartureRow>[] = [
    { id: "date", label: "Fecha", type: "date", value: (row) => `${row.date}T${row.time ?? "23:59"}` },
    { id: "seats", label: "Pasajeros", type: "number", value: (row) => row.seats_taken },
  ];

  return (
    <DataTable
      screen="operaciones-salidas-compartidas"
      rows={items}
      columns={columns}
      getKey={(row) => row.code}
      entityLabel="salidas"
      searchText={(row) => `${row.code} ${row.label} ${row.product.name} ${row.guide?.name ?? ""} ${row.driver?.name ?? ""} ${row.vehicle?.name ?? ""}`}
      searchPlaceholder="Buscar salida, producto o recurso"
      metrics={metrics}
      filters={filters}
      sorts={sorts}
    />
  );
}

function Offers({ preview, onVehicle }: { preview: SharedDeparturePreview | null; onVehicle: (id: string) => void }) {
  if (!preview || (preview.offers.vehicles.length === 0 && !preview.offers.split)) return null;
  return (
    <div className="flex flex-col gap-2 rounded-xl bg-surface-2 px-3.5 py-3 text-[12.5px]">
      <b className="font-semibold text-fg">Para que todos tengan asiento</b>
      {preview.offers.vehicles.length > 0 && (
        <span className="flex flex-wrap gap-1.5">
          {preview.offers.vehicles.map((vehicle) => (
            <Button key={vehicle.value} size="sm" variant="secondary" icon={<Bus size={14} />} onClick={() => onVehicle(vehicle.value)}>
              {vehicle.label} · {vehicle.capacity} asientos
            </Button>
          ))}
        </span>
      )}
      {preview.offers.split && <span className="text-fg-2">También puedes dividir la salida: pasa algunas reservas a una salida nueva con su propio vehículo.</span>}
    </div>
  );
}

export function SharedAssignAction({ departure, options, trigger }: { departure: SharedDepartureDetail; options: ResourceOptions; trigger?: (open: () => void) => ReactNode }) {
  const [ack, setAck] = useState(false);
  const [push, setPush] = useState(false);
  const [whatsapp, setWhatsapp] = useState(false);
  const [picked, setPicked] = useState<Picked>({ guide_id: departure.guide?.id ?? "", driver_id: departure.driver?.id ?? "", vehicle_id: departure.vehicle?.id ?? "" });
  const [preview, setPreview] = useState<SharedDeparturePreview | null>(null);
  const [checking, start] = useTransition();
  const none = [{ value: "", label: "Sin asignar" }];
  const check = (next: Picked) =>
    start(async () => {
      setPreview(next.guide_id || next.driver_id || next.vehicle_id ? await previewSharedDeparture(departure.code, next) : null);
    });
  const pick = (key: keyof Picked) => (value: string) => {
    const next = { ...picked, [key]: value };
    setPicked(next);
    check(next);
  };
  const assigned = departure.resource_status !== "pendiente";
  const recipients = preview?.context.recipients ?? 0;
  const label = assigned ? "Reasignar" : "Asignar recursos";
  return (
    <OpsStep
      step="shared_assign"
      target={departure.code}
      version={departure.lock_version}
      label={label}
      icon={<Truck size={16} />}
      variant="primary"
      title={label}
      description={`${departure.label} · ${when(departure)} · ${departure.seats_taken} pasajeros en ${departure.reservations === 1 ? "1 reserva" : `${departure.reservations} reservas`}`}
      submitLabel="Guardar asignación"
      successToast="Recursos asignados a toda la salida."
      trigger={(open) => {
        const launch = () => {
          open();
          setTimeout(() => check(picked), 0);
        };
        return trigger ? trigger(launch) : <Button variant="primary" icon={<Truck size={16} />} iconOnlyOnMobile onClick={launch}>{label}</Button>;
      }}
    >
      <ConfirmNote>Guía, conductor y vehículo se asignan una sola vez y los heredan todas las reservas de la salida.</ConfirmNote>
      {preview && (
        <div className="grid grid-cols-3 gap-2 text-[12px]">
          <span className="rounded-xl bg-surface-2 px-3 py-2">
            <span className="block text-fg-3">Pasajeros</span>
            <b className="text-[13px]">{preview.context.passengers}</b>
          </span>
          <span className="rounded-xl bg-surface-2 px-3 py-2">
            <span className="block text-fg-3">Reservas</span>
            <b className="text-[13px]">{preview.context.reservations}</b>
          </span>
          <span className="rounded-xl bg-surface-2 px-3 py-2">
            <span className="block text-fg-3">Idiomas del grupo</span>
            <b className="block truncate text-[13px]">{preview.context.languages.length ? preview.context.languages.join(", ") : "Español"}</b>
          </span>
        </div>
      )}
      <SelectField label="Guía" name="guide_id" options={[...none, ...options.guides]} value={picked.guide_id} onChange={pick("guide_id")} searchable />
      <SelectField label="Conductor" name="driver_id" options={[...none, ...driverOptions(options.drivers, departure.date, todayIso())]} value={picked.driver_id} onChange={pick("driver_id")} searchable />
      <SelectField label="Vehículo" name="vehicle_id" options={[...none, ...options.vehicles]} value={picked.vehicle_id} onChange={pick("vehicle_id")} searchable />
      <PreviewList preview={preview} checking={checking} />
      <Offers preview={preview} onVehicle={pick("vehicle_id")} />
      {preview && preview.warnings.length > 0 && preview.blocks.length === 0 && <SwitchField label="Asumo las advertencias" hint="Quedan registradas con tu nombre en la salida y en cada reserva." name="ack_warnings" checked={ack} onCheckedChange={setAck} />}
      <fieldset className="flex flex-col gap-2.5">
        <legend className="mb-1.5 text-[13px] font-semibold text-fg">Avisar al equipo</legend>
        <SwitchField label="Push a la app del operador" name="notify_push" checked={push} onCheckedChange={setPush} />
        <SwitchField label="WhatsApp" name="notify_whatsapp" checked={whatsapp} onCheckedChange={setWhatsapp} />
        {push && <input type="hidden" name="notify" value="push" />}
        {whatsapp && <input type="hidden" name="notify" value="whatsapp" />}
        {(push || whatsapp) && (
          <ConfirmNote tone={recipients ? "neutral" : "warn"}>
            {recipients ? `Recibe un solo aviso por salida ${recipients === 1 ? "la persona asignada" : `cada una de las ${recipients} personas asignadas`}.` : "El guía o conductor elegido no tiene usuario vinculado: no recibirá el aviso."}
          </ConfirmNote>
        )}
      </fieldset>
    </OpsStep>
  );
}

export function SharedEditAction({ departure, costs }: { departure: SharedDepartureDetail; costs: boolean }) {
  return (
    <OpsStep
      step="shared_update"
      target={departure.code}
      version={departure.lock_version}
      label="Editar"
      icon={<Pencil size={16} />}
      title="Editar salida"
      description={`${departure.label} · ${when(departure)}`}
      submitLabel="Guardar"
      successToast="Salida actualizada."
      trigger={(open) => (
        <Button variant="secondary" icon={<Pencil size={16} />} iconOnlyOnMobile onClick={open}>
          Editar
        </Button>
      )}
    >
      <SelectField label="Estado" name="status" options={[{ value: "abierta", label: "Abierta", hint: "Recibe nuevas reservas" }, { value: "cerrada", label: "Cerrada", hint: "Las nuevas reservas forman otra salida" }]} defaultValue={departure.status === "cerrada" ? "cerrada" : "abierta"} />
      <TextField label="Mínimo de pasajeros" name="min_pax" type="number" min={1} max={200} required defaultValue={departure.min_pax} hint="Por debajo de este número el equipo recibe un aviso antes de la hora de corte." />
      <SelectField label="Idioma de la salida" name="language" options={[{ value: "", label: "Sin idioma fijo" }, ...departure.languages]} defaultValue={departure.language ?? ""} />
      <TextField label="Punto de encuentro" name="meeting_point" maxLength={200} defaultValue={departure.meeting_point ?? ""} />
      {costs && (
        <div className="grid grid-cols-[1fr_auto] gap-2">
          <TextField label="Costo compartido" name="shared_cost" inputMode="decimal" required defaultValue={departure.shared_cost ?? "0.00"} hint="Vehículo y guía de toda la salida; se reparte entre las reservas según sus pasajeros." />
          <SelectField label="Moneda" name="cost_currency" options={[{ value: "PEN", label: "Soles" }, { value: "USD", label: "Dólares" }]} defaultValue={departure.cost_currency ?? "PEN"} />
        </div>
      )}
      <TextArea label="Notas para el equipo" name="notes" maxLength={2000} rows={3} defaultValue={departure.notes ?? ""} />
    </OpsStep>
  );
}

export function SharedSplitAction({ departure }: { departure: SharedDepartureDetail }) {
  const router = useRouter();
  const movable = departure.members.filter((member) => SHARED_MOVABLE.includes(member.status));
  if (movable.length < 2) return null;
  return (
    <OpsStep
      step="shared_split"
      target={departure.code}
      label="Dividir"
      icon={<Scissors size={16} />}
      title="Dividir salida"
      description={`${departure.label} · ${when(departure)}`}
      submitLabel="Crear salida nueva"
      successToast="Se creó la salida nueva."
      onDone={(state) => (state.code ? router.push(sharedHref(state.code)) : router.refresh())}
      trigger={(open) => (
        <Button variant="secondary" icon={<Scissors size={16} />} iconOnlyOnMobile onClick={open}>
          Dividir
        </Button>
      )}
    >
      <ConfirmNote>Las reservas que elijas pasan a una salida nueva del mismo tour, fecha y hora, sin recursos. Asígnale después su propio vehículo.</ConfirmNote>
      <ToggleChips label="Reservas que pasan a la salida nueva" name="assignment_ids" options={movable.map((member) => ({ value: member.assignment_id, label: `${member.reservation.code} · ${member.pax} pasajeros`, hint: member.reservation.client }))} />
    </OpsStep>
  );
}

export function SharedMoveAction({ departure, member }: { departure: SharedDepartureDetail; member: SharedDepartureMember }) {
  const [ack, setAck] = useState(false);
  if (!SHARED_MOVABLE.includes(member.status)) return <RowIcon tone="edit" label="Mover" icon={<ArrowLeftRight size={15} />} disabledHint="El servicio ya empezó o terminó" />;
  const options = [
    { value: "", label: "Servicio privado", hint: "Sale de la salida y se asigna por separado" },
    ...departure.targets.map((target) => ({ value: target.code, label: `${target.code}${target.time ? ` · ${target.time}` : ""}`, hint: `${target.capacity === null ? `${target.seats_taken} pasajeros` : `${target.seats_taken} de ${target.capacity} plazas`}${target.language ? ` · ${target.language}` : ""}` })),
  ];
  return (
    <OpsStep
      step="shared_move"
      target={member.assignment_id}
      formKey={`${member.assignment_id}-move`}
      label="Mover"
      icon={<ArrowLeftRight size={16} />}
      title="Mover reserva"
      description={`${member.reservation.code} · ${member.reservation.client} · ${member.pax} pasajeros`}
      submitLabel="Mover"
      successToast="Reserva movida."
      trigger={(open) => <RowIcon tone="edit" label="Mover o desenganchar" icon={<ArrowLeftRight size={15} />} onClick={open} />}
    >
      <SelectField label="Destino" name="departure" options={options} defaultValue="" />
      <ConfirmNote>Al moverla, la reserva deja los recursos de esta salida y toma los de la salida destino. Como servicio privado no vuelve a unirse sola a ninguna salida.</ConfirmNote>
      <SwitchField label="Asumo las advertencias" hint="Si el destino supera su aforo o tiene otra hora o idioma, el cambio se registra con tu nombre." name="ack_warnings" checked={ack} onCheckedChange={setAck} />
    </OpsStep>
  );
}

export function SharedQuickActions({ departure }: { departure: SharedDepartureDetail }) {
  const { run, pending, error } = useQuickStep();
  const waiting = pending ? "Un momento…" : undefined;
  return (
    <span className="flex flex-col items-end">
      <span className="flex gap-1.5">
        {departure.resource_status === "asignada" && <RowIcon tone="neutral" label="Registrar confirmación de los recursos" icon={<UserCheck size={15} />} onClick={() => run({ step: "shared_confirm", target: departure.code })} disabledHint={waiting} />}
        {departure.resource_status !== "pendiente" && <RowIcon tone="delete" label="Liberar recursos de toda la salida" icon={<UserMinus size={15} />} onClick={() => run({ step: "shared_release", target: departure.code })} disabledHint={waiting} />}
      </span>
      <QuickError message={error} />
    </span>
  );
}
