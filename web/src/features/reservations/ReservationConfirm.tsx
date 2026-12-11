"use client";

import { CircleAlert, LoaderCircle, Users } from "lucide-react";
import { useEffect, useState } from "react";
import { previewConfirm, previewOperationOrder } from "@/app/(backoffice)/reservas/actions";
import { CheckItem } from "@/components/ui/CheckItem";
import { formatDate } from "@/lib/format";
import type { ConfirmPreview, OperationOrderPreview } from "@/lib/reservations";
import { withRetry } from "@/lib/retry";
import { ReservationRescheduleAction } from "./ReservationChangeActions";

function Check({ ok, title, detail, delay, children }: { ok: boolean; title: string; detail: string; delay: number; children?: React.ReactNode }) {
  return (
    <CheckItem tone={ok ? "ok" : "bad"} title={title} detail={detail} delay={delay}>
      {children}
    </CheckItem>
  );
}

export function OperationOrderPreviewList({ code }: { code: string }) {
  const [plan, setPlan] = useState<OperationOrderPreview | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    withRetry(() => previewOperationOrder(code))
      .then((result) => {
        if (!active) return;
        setPlan(result.plan);
        setError(result.message);
      })
      .catch(() => {
        if (active) setError("No pudimos preparar la vista previa. Cierra el panel y vuelve a abrirlo.");
      });
    return () => {
      active = false;
    };
  }, [code]);

  if (error) return <p className="text-[13px] text-bad">{error}</p>;
  if (!plan)
    return (
      <p className="flex items-center gap-2 text-[13px] text-fg-3">
        <LoaderCircle size={15} className="animate-spin" />
        Preparando la orden…
      </p>
    );

  return (
    <section className="flex flex-col gap-4" data-testid="operation-order-preview">
      {plan.blocker && <CheckItem tone="bad" title="No se puede generar" detail={plan.blocker} />}
      <div className="flex flex-col gap-2">
        <h3 className="text-[13px] font-semibold text-fg-2">{plan.assignments.length === 0 ? "Sin asignaciones" : plan.assignments.length === 1 ? "1 asignación por cubrir" : `${plan.assignments.length} asignaciones por cubrir`}</h3>
        {plan.assignments.length === 0 ? (
          <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[12.5px] text-fg-2">La reserva no tiene tours ni traslados que necesiten guía, conductor o vehículo. La orden nace planificada.</p>
        ) : (
          plan.assignments.map((item, index) => <CheckItem key={`${item.name}-${item.date}-${index}`} compact tone="warn" title={item.name} detail={`${formatDate(item.date)}${item.time ? ` · ${item.time}` : ""} · guía, conductor y vehículo por asignar`} delay={index * 40} />)
        )}
      </div>
      <div className="flex flex-col gap-2">
        <h3 className="text-[13px] font-semibold text-fg-2">{plan.tasks.length} tareas de seguimiento</h3>
        <ol className="flex flex-col gap-1 rounded-xl bg-surface-2 px-3.5 py-3 text-[12.5px] text-fg-2">
          {plan.tasks.map((task, index) => (
            <li key={task} className="flex gap-2">
              <span className="w-4 flex-none text-fg-3 tabular-nums">{index + 1}.</span>
              {task}
            </li>
          ))}
        </ol>
      </div>
    </section>
  );
}

export function ConfirmChecklist({ code }: { code: string }) {
  const [plan, setPlan] = useState<ConfirmPreview | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    withRetry(() => previewConfirm(code))
      .then((result) => {
        if (!active) return;
        setPlan(result.plan);
        setError(result.message);
      })
      .catch(() => {
        if (active) setError("No pudimos revisar la disponibilidad. Cierra el panel y vuelve a abrirlo.");
      });
    return () => {
      active = false;
    };
  }, [code]);

  if (error) return <p className="text-[13px] text-bad">{error}</p>;
  if (!plan)
    return (
      <p className="flex items-center gap-2 text-[13px] text-fg-3">
        <LoaderCircle size={15} className="animate-spin" />
        Revisando la disponibilidad de cada servicio…
      </p>
    );

  return (
    <section className="flex flex-col gap-2" data-testid="confirm-checklist">
      {plan.services.map((service, index) => (
        <Check key={service.code} ok={service.ok} title={service.name} detail={`${formatDate(service.date)} · ${service.message}`} delay={index * 50}>
          {service.alternatives.length > 0 && (
            <span className="mt-1 block text-[12.5px] text-fg-2">
              Salidas con cupo: {service.alternatives.map((item) => `${item.ref} el ${formatDate(item.date)} (${item.free})`).join(" · ")}
            </span>
          )}
        </Check>
      ))}
      <Check ok={plan.passengers.ok} title="Pasajeros" detail={plan.passengers.ok ? `${plan.passengers.count} registrados.` : "Registra al menos un pasajero antes de confirmar."} delay={plan.services.length * 50} />
      {plan.blocked ? (
        <div className="flex flex-col gap-2 rounded-xl bg-[color-mix(in_srgb,var(--bad)_9%,transparent)] px-3.5 py-3 text-[13px] text-bad">
          <span className="flex items-start gap-2">
            <CircleAlert size={16} className="mt-0.5 flex-none" />
            {plan.reschedule ? "Confirmación bloqueada: hay servicios sin cupo en su fecha. Reprograma el viaje a una fecha con disponibilidad." : "Confirmación bloqueada: resuelve los puntos marcados antes de confirmar."}
          </span>
          {plan.reschedule && (
            <span onSubmit={(event) => event.stopPropagation()}>
              <ReservationRescheduleAction code={code} labeled />
            </span>
          )}
        </div>
      ) : (
        <p className="flex items-start gap-2 text-[12.5px] text-fg-2">
          <Users size={15} className="mt-0.5 flex-none text-fg-3" />
          {plan.waiting ? "Hay servicios esperando al proveedor: la reserva queda pendiente de proveedor hasta que respondan." : "Todo listo. Si la reserva no tiene cuotas, se crean el anticipo y el saldo según las políticas comerciales."}
        </p>
      )}
    </section>
  );
}
