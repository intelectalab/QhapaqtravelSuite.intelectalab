"use client";

import { CheckCheck, Clock, PlaneLanding, PlaneTakeoff, Timer } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction, type PanelActionState } from "@/components/ui/PanelAction";
import { TimeField } from "@/components/ui/TimeField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { cn } from "@/lib/cn";
import type { ScheduleState, ScheduleWarning } from "@/lib/schedule";

const ICONS = { cruce: Timer, antes_de_llegada: PlaneLanding, despues_del_vuelo: PlaneTakeoff } as const;

const initial: PanelActionState = { message: null, done: false };

export function ScheduleList({ items, compact = false }: { items: ScheduleWarning[]; compact?: boolean }) {
  return (
    <ul className="grid gap-1.5">
      {items.map((item) => {
        const Icon = ICONS[item.type as keyof typeof ICONS] ?? Clock;
        return (
          <li key={item.key} className={cn("lift flex items-start gap-2.5 rounded-xl px-3 py-2 text-[12.5px]", item.acknowledged ? "bg-surface-2 text-fg-3" : "bg-[color-mix(in_srgb,var(--warn)_9%,var(--surface))] text-fg-2")}>
            <Icon size={15} className={cn("mt-0.5 flex-none", item.acknowledged ? "text-fg-3" : "text-warn")} />
            <span className="min-w-0 flex-1">{item.text}</span>
            {!compact && item.acknowledged && <span className="flex flex-none items-center gap-1 text-[11.5px] font-semibold"><CheckCheck size={13} />Revisado</span>}
          </li>
        );
      })}
    </ul>
  );
}

export function ScheduleCard({ state, onAck, times }: { state: ScheduleState; onAck?: (keys: string[]) => Promise<{ message: string | null }>; times?: (state: PanelActionState, form: FormData) => Promise<PanelActionState> }) {
  const router = useRouter();
  const [pending, start] = useTransition();
  const [message, setMessage] = useState<string | null>(null);
  const open = state.items.filter((item) => !item.acknowledged);
  if (state.items.length === 0 && !times) return null;
  const ack = () =>
    start(async () => {
      if (!onAck) return;
      const result = await onAck(open.map((item) => item.key));
      setMessage(result.message);
      if (!result.message) router.refresh();
    });
  return (
    <Card>
      <TintCardTitle
        icon={Clock}
        title="Horarios del itinerario"
        aside={
          <span className="flex items-center gap-2">
            {times && (
              <PanelAction label="Horas de vuelo" icon={<PlaneLanding size={15} />} size="sm" variant="ghost" formId={`vuelos-${state.code ?? "reserva"}`} title="Horas de vuelo" description="Con la llegada y el regreso se avisa si un servicio empieza antes de aterrizar o termina después del vuelo." submitLabel="Guardar" action={times} initial={initial} successToast="Horas de vuelo guardadas." onDone={() => router.refresh()}>
                {(form) => (
                  <>
                    <div className="grid grid-cols-2 gap-3">
                      <TimeField label="Llegada del vuelo" name="arrival_time" step={5} defaultValue={state.arrival_time ?? null} icon={<PlaneLanding size={16} />} />
                      <TimeField label="Vuelo de regreso" name="departure_time" step={5} defaultValue={state.departure_time ?? null} icon={<PlaneTakeoff size={16} />} />
                    </div>
                    {form.message && <p className="text-[13px] font-medium text-bad">{form.message}</p>}
                  </>
                )}
              </PanelAction>
            )}
            {onAck && open.length > 0 && (
              <Button size="sm" icon={<CheckCheck size={15} />} disabled={pending} onClick={ack}>
                Marcar revisados
              </Button>
            )}
          </span>
        }
      />
      <p className="mb-3 flex items-center gap-1.5 text-[12.5px] text-fg-3">
        {state.items.length === 0 ? "Sin cruces de horario." : open.length === 0 ? "Todos los avisos están revisados." : `${open.length} ${open.length === 1 ? "aviso por revisar" : "avisos por revisar"}.`}
        {(state.arrival_time || state.departure_time) && ` Vuelo: llega ${state.arrival_time ?? "—"} · regresa ${state.departure_time ?? "—"}.`}
        <InfoTip>Se revisa que dos servicios del mismo día no se pisen, que nada empiece antes de que llegue el vuelo y que nada termine después del vuelo de regreso. Un servicio sin duración en el catálogo se supone de la duración de Configuración › Operaciones. Es un aviso: marcarlo como revisado no cambia la reserva.</InfoTip>
      </p>
      {state.items.length > 0 && <ScheduleList items={state.items} />}
      {message && <p className="mt-2 text-[13px] font-medium text-bad">{message}</p>}
    </Card>
  );
}
