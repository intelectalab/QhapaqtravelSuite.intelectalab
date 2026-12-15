"use client";

import { PersonNameFields } from "@/features/crm/PersonNameFields";
import { guessPersonName } from "@/lib/person-name";
import { Ban, CircleX, ListX, Pencil, Plus, ShieldQuestion } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, type ReactNode } from "react";
import { reservationStep, type ReservationState } from "@/app/(backoffice)/reservas/actions";
import { RowIcon } from "@/components/table/RowActions";
import { Button } from "@/components/ui/Button";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { DateField } from "@/components/ui/DateField";
import { TextField } from "@/components/ui/TextField";
import { cn } from "@/lib/cn";
import { amountAttr, formatDate, formatMoney } from "@/lib/format";
import { ReservationLockInput } from "./ReservationLock";
import { PAX_TYPE, RELATIONSHIPS, type ReservationCancellation, type ReservationDetail, type ReservationPassenger } from "@/lib/reservations";

const initial: ReservationState = { message: null, done: false };

interface StepProps {
  code: string;
  step: string;
  label: string;
  icon: ReactNode;
  variant?: "primary" | "secondary" | "ghost";
  title: string;
  description?: ReactNode;
  submitLabel: string;
  trigger?: (open: () => void) => ReactNode;
  defaultOpen?: boolean;
  formKey?: string;
  onDone?: () => void;
  testId?: string;
  confirmTestId?: string;
  successToast?: string;
  children?: ReactNode | ((state: ReservationState) => ReactNode);
}

const inline = async (state: ReservationState, form: FormData) => {
  const next = await reservationStep(state, form);
  return next.errors && Object.keys(next.errors).length > 0 ? { ...next, message: null } : next;
};

export function Step({ code, step, label, icon, variant = "secondary", title, description, submitLabel, trigger, defaultOpen, formKey, onDone, testId, confirmTestId, successToast, children }: StepProps) {
  const router = useRouter();
  return (
    <PanelAction<ReservationState>
      label={label}
      icon={icon}
      variant={variant}
      formId={`reservation-${step}-${formKey ?? code}`}
      title={title}
      description={description}
      submitLabel={submitLabel}
      action={typeof children === "function" ? inline : reservationStep}
      initial={initial}
      trigger={trigger}
      defaultOpen={defaultOpen}
      onDone={onDone ?? (() => router.refresh())}
      testId={testId}
      confirmTestId={confirmTestId}
      successToast={successToast}
    >
      {(state) => (
        <>
          <input type="hidden" name="code" value={code} />
          <input type="hidden" name="step" value={step} />
          <ReservationLockInput />
          {typeof children === "function" ? children(state) : children}
        </>
      )}
    </PanelAction>
  );
}

export function ReservationEditAction({ reservation, defaultOpen }: { reservation: ReservationDetail; defaultOpen?: boolean }) {
  return (
    <Step code={reservation.code} step="update" label="Editar" icon={<Pencil size={16} />} title="Editar reserva" description={`${reservation.title} · ${reservation.code}`} submitLabel="Guardar cambios" defaultOpen={defaultOpen}>
      <TextArea label="Notas para Operaciones" name="notes" rows={5} maxLength={2000} defaultValue={reservation.notes ?? ""} placeholder="Pedidos especiales, horarios de vuelo, alergias del grupo." />
      <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[12.5px] text-fg-2">Para cambiar fechas, servicios o número de pasajeros con su impacto en el precio, usa Modificar o Reprogramar en esta misma ficha.</p>
    </Step>
  );
}

function PassengerFields({ passenger }: { passenger?: ReservationPassenger }) {
  const [lead, setLead] = useState(passenger?.is_lead ?? false);
  return (
    <>
      <PersonNameFields value={passenger && !passenger.is_placeholder ? (passenger.given_names ? passenger : guessPersonName(passenger.full_name)) : undefined} />
      <ChoiceGroup label="Tipo" name="pax_type" options={Object.entries(PAX_TYPE).map(([value, label]) => ({ value, label }))} defaultValue={passenger?.pax_type ?? "ADT"} />
      <div className="grid grid-cols-[0.8fr_1.2fr] gap-3">
        <SelectField label="Documento" name="doc_type" options={[{ value: "DNI", label: "DNI" }, { value: "Pasaporte", label: "Pasaporte" }, { value: "CE", label: "Carné de extranjería" }]} defaultValue={passenger?.doc_type ?? ""} placeholder="Elegir" />
        <TextField label="Número" name="doc_number" required maxLength={30} defaultValue={passenger?.doc_number ?? ""} />
      </div>
      <div className="grid grid-cols-2 gap-3">
        <DateField label="Nacimiento" name="birth_date" required defaultValue={passenger?.birth_date} tip="La edad a la fecha del viaje define el tipo según las reglas del producto." />
        <TextField label="Nacionalidad" name="nationality" required maxLength={60} defaultValue={passenger?.nationality ?? ""} placeholder="Peruana" />
      </div>
      <div className="grid grid-cols-2 gap-3">
        <TextField label="Teléfono" name="phone" maxLength={30} defaultValue={passenger?.phone ?? ""} />
        <TextField label="Correo" name="email" type="email" maxLength={150} defaultValue={passenger?.email ?? ""} />
      </div>
      <SelectField label="Relación con el titular" name="relationship" options={RELATIONSHIPS.map((value) => ({ value, label: value }))} defaultValue={passenger?.relationship ?? ""} placeholder="Elegir" />
      <TextField label="Alimentación o salud (opcional)" name="diet_notes" maxLength={200} defaultValue={passenger?.diet_notes ?? ""} placeholder="Vegetariano, alergia al maní…" />
      <SwitchField label="Es el titular de la reserva" hint="Recibe las comunicaciones del viaje." name="is_lead" checked={lead} onCheckedChange={setLead} />
    </>
  );
}

export function PassengerAddAction({ code }: { code: string }) {
  return (
    <Step code={code} step="passenger" formKey={`${code}-new`} label="Agregar" icon={<Plus size={15} />} title="Agregar pasajero" submitLabel="Agregar pasajero" trigger={(open) => <Button size="sm" variant="ghost" icon={<Plus size={15} />} onClick={open}>Agregar</Button>}>
      <PassengerFields />
    </Step>
  );
}

export function PassengerRowActions({ code, passenger, canRemove }: { code: string; passenger: ReservationPassenger; canRemove: boolean }) {
  return (
    <span className="flex flex-none gap-1.5">
      <Step code={code} step="passenger" formKey={passenger.id} label="Editar" icon={<Pencil size={15} />} title={passenger.is_placeholder ? "Completar pasajero" : "Editar pasajero"} description={passenger.full_name} submitLabel="Guardar" trigger={(open) => <RowIcon tone="edit" label={passenger.is_placeholder ? "Completar datos" : "Editar"} onClick={open} />}>
        <input type="hidden" name="passenger" value={passenger.id} />
        <PassengerFields passenger={passenger} />
      </Step>
      {canRemove ? (
        <Step code={code} step="remove_passenger" formKey={`${passenger.id}-remove`} label="Quitar" icon={<CircleX size={15} />} title="Quitar pasajero" description={`${passenger.full_name} deja de figurar en la reserva. El precio no cambia: para eso usa Modificar.`} submitLabel="Quitar" trigger={(open) => <RowIcon tone="delete" label="Quitar" onClick={open} />}>
          <input type="hidden" name="passenger" value={passenger.id} />
        </Step>
      ) : (
        <RowIcon tone="delete" label="Quitar" disabledHint="La reserva necesita al menos un pasajero" />
      )}
    </span>
  );
}

function ExternalCancelNotice({ preview, partial = false }: { preview: ReservationCancellation; partial?: boolean }) {
  const lines = preview.external ?? [];
  if (lines.length === 0) return null;
  return (
    <section data-testid="cancellation-external" className="rounded-xl bg-[color-mix(in_srgb,var(--violet)_9%,var(--surface))] px-3.5 py-2.5 text-[12.5px] text-fg-2">
      <p className="font-semibold text-fg">{partial ? "Si eliges un servicio de un proveedor externo, se anula también con el proveedor" : "Se anula también con el proveedor externo"}</p>
      <ul className="mt-1.5 flex flex-col gap-1">
        {lines.map((line) => (
          <li key={line.service_id} className="flex flex-wrap items-baseline justify-between gap-2">
            <span className="min-w-0 truncate">
              {line.summary}
              {line.pnr && <span className="ml-1.5 font-mono text-fg-3">{line.pnr}</span>}
            </span>
            <span className={cn("font-semibold", Number(line.penalty) > 0 ? "text-bad" : "text-ok")}>{Number(line.penalty) > 0 ? `Penalidad ${formatMoney(line.penalty, line.currency)}` : "Sin penalidad"}</span>
          </li>
        ))}
      </ul>
      {!partial && preview.external_note && <p className="mt-1.5 text-fg-3">{preview.external_note}</p>}
    </section>
  );
}

function CancelSummary({ preview }: { preview: ReservationCancellation }) {
  const money = (value: string) => formatMoney(value, preview.currency);
  return (
    <>
      <section className="flex flex-col gap-2">
        <h3 className="text-[13.5px] font-semibold">Penalidad por servicio</h3>
        {preview.lines.map((line, index) => (
          <div key={line.code} style={{ animationDelay: `${index * 50}ms` }} className="flex animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] items-start gap-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[13px]">
            <span className="min-w-0 flex-1">
              <b className="block truncate font-semibold">{line.name}</b>
              <span className="text-fg-3">
                {formatDate(line.date)} · {line.days < 0 ? "ya pasó" : line.days === 0 ? "es hoy" : `faltan ${line.days} días`}
              </span>
              <span className="block text-[12px] text-fg-3" title={line.tiers_source === "texto" ? `Deducido del texto: ${line.policy}` : line.policy}>
                {line.tiers}
                {line.tiers_source === "texto" && " (deducido del texto de la política)"}
              </span>
            </span>
            <span className={cn("flex-none rounded-full px-2 py-0.5 text-[12px] font-semibold", line.pct === 0 ? "bg-[color-mix(in_srgb,var(--ok)_14%,transparent)] text-ok" : "bg-[color-mix(in_srgb,var(--bad)_12%,transparent)] text-bad")}>{line.pct} %</span>
          </div>
        ))}
      </section>
      <div className="grid grid-cols-3 gap-2">
        {[
          { id: "cancellation-penalty", label: "Penalidad", value: preview.penalty, tone: Number(preview.penalty) > 0 ? "text-bad" : "text-fg" },
          { id: "cancellation-paid", label: "Pagado", value: preview.paid, tone: "text-fg" },
          { id: "cancellation-refund", label: Number(preview.refund) > 0 ? "Se reembolsa" : "Queda por cobrar", value: Number(preview.refund) > 0 ? preview.refund : preview.owed, tone: Number(preview.refund) > 0 ? "text-ok" : Number(preview.owed) > 0 ? "text-bad" : "text-fg" },
        ].map((item) => (
          <div key={item.label} className="lift rounded-xl border border-line-2 bg-surface px-3 py-2.5">
            <p className="text-[12px] text-fg-3">{item.label}</p>
            <p data-testid={item.id} data-amount={amountAttr(item.value)} className={cn("mt-0.5 text-[16px] font-bold tracking-[-0.02em]", item.tone)}>{money(item.value)}</p>
          </div>
        ))}
      </div>
      <ExternalCancelNotice preview={preview} />
    </>
  );
}

export function ReservationCancelAction({ reservation, preview, defaultOpen, fromRequest = false }: { reservation: ReservationDetail; preview: ReservationCancellation; defaultOpen?: boolean; fromRequest?: boolean }) {
  const requested = preview.request ? preview.request.split(": ") : null;
  return (
    <Step
      code={reservation.code}
      step="cancel"
      label="Cancelar reserva"
      icon={<Ban size={16} />}
      title="Cancelar reserva"
      description="Se liberan los cupos, se cancelan los servicios y las cuotas pendientes. No se puede deshacer."
      submitLabel="Cancelar reserva"
      defaultOpen={defaultOpen}
      confirmTestId="cancellation-confirm"
      successToast="Reserva cancelada."
      trigger={(open) =>
        fromRequest ? (
          <Button size="sm" icon={<Ban size={15} />} onClick={open} data-testid="reservation-cancel-from-request" className="text-bad">
            Procesar cancelación
          </Button>
        ) : (
          <Button iconOnly icon={<Ban size={16} />} label="Cancelar reserva" onClick={open} data-testid="reservation-cancel" className="transition-transform duration-300 hover:-translate-y-0.5" />
        )
      }
    >
      <CancelSummary preview={preview} />
      <SelectField label="Motivo" name="reason" options={preview.reasons.map((value) => ({ value, label: value }))} defaultValue={requested?.[0] ?? ""} placeholder="Elegir" />
      <TextArea label="Detalle" name="detail" rows={3} required minLength={3} maxLength={500} defaultValue={requested?.slice(1).join(": ") ?? ""} placeholder="Qué pasó y quién lo pidió." />
    </Step>
  );
}

function PartialCancelFields({ preview }: { preview: ReservationCancellation }) {
  const [chosen, setChosen] = useState<string[]>([]);
  const money = (value: number) => formatMoney(value, preview.currency);
  const lines = preview.lines.filter((line) => chosen.includes(line.code));
  const factor = Number(preview.factor_k) || 1;
  const value = lines.reduce((sum, line) => sum + Number(line.price), 0);
  const penalty = lines.reduce((sum, line) => sum + Number(line.penalty), 0);
  const credit = Math.round((value - penalty) * factor * 100) / 100;
  const newTotal = Math.max(0, Number(preview.total) - credit);
  const refund = Math.max(0, Number(preview.paid) - newTotal);
  const all = chosen.length > 0 && chosen.length >= preview.lines.length;
  const toggle = (code: string) => setChosen((current) => (current.includes(code) ? current.filter((item) => item !== code) : [...current, code]));
  return (
    <>
      <section className="flex flex-col gap-2">
        <h3 className="text-[13.5px] font-semibold">Servicios a cancelar</h3>
        {preview.lines.map((line) => (
          <label key={line.code} className={cn("flex cursor-pointer items-start gap-3 rounded-xl border px-3.5 py-2.5 text-[13px] transition", chosen.includes(line.code) ? "border-bad/40 bg-[color-mix(in_srgb,var(--bad)_6%,var(--surface))]" : "border-line-2 bg-surface-2")}>
            <input type="checkbox" name="services" value={line.code} checked={chosen.includes(line.code)} onChange={() => toggle(line.code)} className="mt-0.5 h-4 w-4" />
            <span className="min-w-0 flex-1">
              <b className="block truncate font-semibold">{line.name}</b>
              <span className="text-fg-3">
                {formatDate(line.date)} · {line.tiers}
              </span>
            </span>
            <span className={cn("flex-none rounded-full px-2 py-0.5 text-[12px] font-semibold", line.pct === 0 ? "bg-[color-mix(in_srgb,var(--ok)_14%,transparent)] text-ok" : "bg-[color-mix(in_srgb,var(--bad)_12%,transparent)] text-bad")}>{line.pct} %</span>
          </label>
        ))}
      </section>
      {all ? (
        <p className="rounded-xl bg-[color-mix(in_srgb,var(--warn)_12%,transparent)] px-3.5 py-2.5 text-[12.5px] text-fg-2">Elegiste todos los servicios: usa «Cancelar reserva» para cancelarla completa.</p>
      ) : (
        <div className="grid grid-cols-3 gap-2">
          {[
            { label: "Penalidad", value: Math.round(penalty * factor * 100) / 100, tone: penalty > 0 ? "text-bad" : "text-fg" },
            { label: "Nuevo total", value: newTotal, tone: "text-fg" },
            { label: "Se reembolsa", value: refund, tone: refund > 0 ? "text-ok" : "text-fg" },
          ].map((item) => (
            <div key={item.label} className="lift rounded-xl border border-line-2 bg-surface px-3 py-2.5">
              <p className="text-[12px] text-fg-3">{item.label}</p>
              <p className="mt-0.5 text-[16px] font-bold tracking-[-0.02em]"><span className={item.tone}>{money(item.value)}</span></p>
            </div>
          ))}
        </div>
      )}
      <ExternalCancelNotice preview={preview} partial />
    </>
  );
}

export function ReservationPartialCancelAction({ reservation, preview }: { reservation: ReservationDetail; preview: ReservationCancellation }) {
  if (preview.lines.length < 2) return null;
  return (
    <Step
      code={reservation.code}
      step="cancel_services"
      label="Cancelar servicios"
      icon={<ListX size={16} />}
      title="Cancelar parte de los servicios"
      description="Cada servicio se cobra según su política. Las cuotas pendientes se recalculan y, si ya pagó de más, se registra el reembolso."
      submitLabel="Cancelar servicios"
      trigger={(open) => <Button iconOnly icon={<ListX size={16} />} label="Cancelar servicios" onClick={open} data-testid="reservation-cancel-services" className="transition-transform duration-300 hover:-translate-y-0.5" />}
    >
      <PartialCancelFields preview={preview} />
      <SelectField label="Motivo" name="reason" options={preview.reasons.map((value) => ({ value, label: value }))} placeholder="Elegir" />
      <TextArea label="Detalle" name="detail" rows={3} required minLength={3} maxLength={500} placeholder="Qué servicios ya no van y quién lo pidió." />
    </Step>
  );
}

export function ReservationRequestCancelAction({ reservation, preview, defaultOpen }: { reservation: ReservationDetail; preview: ReservationCancellation; defaultOpen?: boolean }) {
  return (
    <Step code={reservation.code} step="request_cancel" label="Solicitar anulación" icon={<ShieldQuestion size={16} />} title="Solicitar anulación" description="Gerencia revisa y procesa la cancelación. Mientras tanto, la reserva sigue vigente." submitLabel="Enviar solicitud" defaultOpen={defaultOpen}>
      <CancelSummary preview={preview} />
      <SelectField label="Motivo" name="reason" options={preview.reasons.map((value) => ({ value, label: value }))} placeholder="Elegir" />
      <TextArea label="Detalle" name="detail" rows={3} required minLength={3} maxLength={500} placeholder="Qué pidió el cliente." />
    </Step>
  );
}

export function ReservationRejectRequestAction({ code, request }: { code: string; request: string }) {
  return (
    <Step code={code} step="reject_request" label="No anular" icon={<CircleX size={15} />} variant="ghost" title="Rechazar la solicitud de anulación" description="La reserva sigue vigente y se avisa a quien la pidió." submitLabel="Rechazar solicitud">
      <input type="hidden" name="request" value={request} />
      <TextArea label="Motivo" name="note" rows={3} required minLength={3} maxLength={500} placeholder="Por ejemplo: el cliente confirmó que viaja." />
    </Step>
  );
}
