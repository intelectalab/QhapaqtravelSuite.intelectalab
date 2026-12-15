"use client";

import { BellRing, CirclePause, CirclePlay, CircleStop, EyeOff, MailCheck, MessageCircleQuestion, Repeat } from "lucide-react";
import Link from "next/link";
import type { ReactNode } from "react";
import { changeQuoteFollowUp, type FollowUpActionState } from "@/app/(backoffice)/cotizaciones/seguimiento-actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { TextArea } from "@/components/ui/TextArea";
import { TintCardTitle } from "@/components/ui/Tinted";
import { activityHref } from "@/features/activities/ActivityRow";
import { cn } from "@/lib/cn";
import { formatDate, formatDateTime } from "@/lib/format";
import { CLIENT_STATUS_TONE, FOLLOW_UP_TONE, KIND_TONE, type QuoteFollowUp } from "@/lib/quote-follow-up";
import { toneStyle } from "@/lib/tone";

const INITIAL: FollowUpActionState = { message: null, done: false };

const MOVES = {
  pause: { label: "Pausar seguimiento", icon: <CirclePause size={16} />, title: "Pausar el seguimiento", description: "No se crean actividades ni se envían recordatorios hasta que lo reanudes. Si mientras tanto el cliente responde o registras una actividad, la cadencia se detiene sola.", submit: "Pausar", note: true },
  resume: { label: "Reanudar seguimiento", icon: <CirclePlay size={16} />, title: "Reanudar el seguimiento", description: "Si el próximo paso ya pasó, se hace en la siguiente revisión, dentro del horario de atención.", submit: "Reanudar", note: false },
  stop: { label: "Cortar seguimiento", icon: <CircleStop size={16} />, title: "Cortar el seguimiento", description: "La cadencia termina para esta cotización. Si la vuelves a enviar, empieza de nuevo.", submit: "Cortar", note: true },
} as const;

function MoveAction({ code, move }: { code: string; move: keyof typeof MOVES }) {
  const meta = MOVES[move];
  return (
    <PanelAction<FollowUpActionState>
      label={meta.label}
      icon={meta.icon}
      formId={`quote-follow-up-${move}-${code}`}
      title={meta.title}
      description={meta.description}
      submitLabel={meta.submit}
      action={changeQuoteFollowUp}
      initial={INITIAL}
      successToast={move === "pause" ? "Seguimiento en pausa." : move === "resume" ? "Seguimiento reanudado." : "Seguimiento cortado."}
      trigger={(open) => <Button iconOnly size="sm" variant="ghost" icon={meta.icon} label={meta.label} onClick={open} data-testid={`quote-follow-up-${move}`} className="transition-transform duration-300 hover:-translate-y-0.5" />}
    >
      {() => (
        <>
          <input type="hidden" name="code" value={code} />
          <input type="hidden" name="move" value={move} />
          {meta.note && <TextArea label="Motivo (opcional)" name="note" rows={3} maxLength={300} placeholder={move === "pause" ? "Ejemplo: está de viaje hasta el lunes." : "Ejemplo: prefiere que lo llame yo."} />}
        </>
      )}
    </PanelAction>
  );
}

function Node({ done, current, children, index }: { done: boolean; current: boolean; children: ReactNode; index: number }) {
  return (
    <li style={{ animationDelay: `${index * 70}ms` }} className="relative animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] text-[13px]">
      <span className={cn("absolute -left-[27px] top-0.5 h-3.5 w-3.5 rounded-full ring-4 ring-surface transition-transform duration-300", done ? "bg-[var(--tint)]" : current ? "bg-surface border-2 border-[var(--tint)] scale-110" : "bg-line")} />
      {children}
    </li>
  );
}

export function QuoteFollowUpCard({ data }: { data: QuoteFollowUp }) {
  const unseen = data.situation.kind === "no_vista";
  const history = [...data.steps].reverse();
  const open = data.status === "activa" || data.status === "pausada";
  return (
    <Card>
      <TintCardTitle
        icon={Repeat}
        title="Cadencia de seguimiento"
        aside={
          <span className="flex items-center gap-1">
            <Badge tone={FOLLOW_UP_TONE[data.status]}>{data.status_label}</Badge>
            {data.can.pause && <MoveAction code={data.quote} move="pause" />}
            {data.can.resume && <MoveAction code={data.quote} move="resume" />}
            {data.can.stop && <MoveAction code={data.quote} move="stop" />}
          </span>
        }
      />

      {data.status === "apagada" ? (
        <p className="text-[13.5px] text-fg-3">
          El seguimiento automático está apagado para tu agencia. Lo enciendes en{" "}
          <Link href="/admin/configuracion?seccion=seguimiento" className="font-semibold text-[var(--tint)] hover:underline">
            Configuración › Seguimiento de cotizaciones
          </Link>
          .
        </p>
      ) : data.status === "sin_iniciar" ? (
        <p className="text-[13.5px] text-fg-3">Empieza sola cuando envías la cotización al cliente.</p>
      ) : (
        <div className="flex flex-col gap-4">
          <div style={toneStyle(KIND_TONE[data.situation.kind])} className="lift group flex items-start gap-3 rounded-tile border border-[color-mix(in_srgb,var(--tint)_22%,transparent)] bg-[color-mix(in_srgb,var(--tint)_7%,var(--surface))] p-3.5">
            <span className="grid h-9 w-9 flex-none place-items-center rounded-xl bg-[var(--tint)] text-white transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110">{unseen ? <EyeOff size={17} /> : <MessageCircleQuestion size={17} />}</span>
            <span className="min-w-0">
              <b className="flex items-center gap-1.5 text-[13.5px] font-semibold text-fg">
                {data.situation.label}
                <InfoTip label="Por qué cambia el mensaje">
                  {unseen
                    ? "El cliente aún no abre la propuesta: puede que no le llegara, que cayera en correo no deseado o que el dato esté mal. El siguiente paso te pide confirmar que la recibió y, si tu agencia lo activó, se la reenvía por otro canal."
                    : "El cliente abrió la propuesta y no respondió: suele ser precio, fechas o que lo está consultando. El siguiente paso te pide preguntarle qué le falta para decidir y, si tu agencia lo activó, le escribe con esa pregunta."}
                </InfoTip>
              </b>
              <span className="text-[12.5px] text-fg-2">{unseen ? "Siguiente paso: confirmar que le llegó." : "Siguiente paso: preguntar qué le falta para decidir."}</span>
            </span>
          </div>

          <ol className="flex flex-col gap-3.5 border-l-2 border-line-2 pl-5" style={toneStyle(FOLLOW_UP_TONE[data.status] === "mute" ? "t1" : FOLLOW_UP_TONE[data.status])}>
            {history.map((step, index) => (
              <Node key={`${step.step_no}-${step.executed_at}`} done current={false} index={index}>
                <b className="font-semibold">Paso {step.step_no}</b>
                <span className="ml-1.5 text-[12px] text-fg-3">{formatDateTime(step.executed_at)}</span>
                <span className="mt-1 flex flex-wrap items-center gap-1.5">
                  <Badge tone={KIND_TONE[step.kind]}>{step.kind_label}</Badge>
                  <Badge tone={CLIENT_STATUS_TONE[step.client_status]}>{step.client_channel_label ? `${step.client_status_label} por ${step.client_channel_label}` : step.client_status_label}</Badge>
                </span>
                {step.activity && (
                  <Link href={activityHref(step.activity.code)}className="mt-1 block truncate text-[12.5px] text-fg-2 hover:text-[var(--tint)] hover:underline">
                    {step.activity.code} · {step.activity.subject}
                  </Link>
                )}
                {step.client_detail && <span className="mt-0.5 block text-[12px] text-fg-3">{step.client_detail}</span>}
              </Node>
            ))}
            {data.plan.map((item, index) => (
              <Node key={`plan-${item.step_no}`} done={false} current={index === 0} index={history.length + index}>
                <b className={cn("font-semibold", index === 0 ? "text-fg" : "text-fg-2")}>Paso {item.step_no}</b>
                <span className="ml-1.5 text-[12px] text-fg-3">{index === 0 ? "toca el " : "hacia el "}{formatDate(item.at)}</span>
              </Node>
            ))}
            {data.status === "pausada" && data.paused && (
              <Node done={false} current index={history.length}>
                <b className="flex items-center gap-1.5 font-semibold"><CirclePause size={14} className="text-warn" />En pausa</b>
                <span className="text-[12px] text-fg-3">{[data.paused.by, data.paused.at ? formatDateTime(data.paused.at) : null].filter(Boolean).join(" · ")}</span>
              </Node>
            )}
          </ol>

          {data.stop && (
            <p className="flex items-start gap-2 rounded-[12px] bg-surface-2 px-3 py-2.5 text-[12.5px] text-fg-2">
              <CircleStop size={15} className="mt-0.5 flex-none text-fg-3" />
              <span>
                <b className="font-semibold text-fg">{data.stop.label}</b>
                {data.stop.detail && <span className="block">{data.stop.detail}</span>}
                <span className="block text-fg-3">{[data.stop.by, data.stop.at ? formatDateTime(data.stop.at) : null].filter(Boolean).join(" · ")}</span>
              </span>
            </p>
          )}

          <p className="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-line-2 pt-3 text-[12px] text-fg-3">
            <span className="flex items-center gap-1">
              {data.client_reminders ? <MailCheck size={13} /> : <BellRing size={13} />}
              {data.client_reminders ? "Con recordatorio al cliente" : "Solo actividades para ti"}
            </span>
            <span className="flex items-center gap-1">
              Mensaje de {data.purpose.toLowerCase()}
              <InfoTip label="Mensaje de servicio">El cliente pidió esta cotización, así que el recordatorio es de servicio y no publicidad: no lo filtra la baja de marketing. Se corta solo cuando responde, cuando la aprueba o rechaza, o cuando registras una actividad con él.</InfoTip>
            </span>
            {open && data.max_steps > 0 && <span>{data.steps_done} de {data.max_steps} pasos</span>}
          </p>
        </div>
      )}
    </Card>
  );
}
