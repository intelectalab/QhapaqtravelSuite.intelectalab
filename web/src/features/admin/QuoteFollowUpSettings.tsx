"use client";

import { BellRing, CalendarClock, EyeOff, Mail, MessageCircleQuestion, Repeat, ShieldAlert, ShieldCheck } from "lucide-react";
import { useState } from "react";
import { updateQuoteFollowUp } from "@/app/(backoffice)/admin/configuracion/seguimiento-actions";
import { Badge } from "@/components/ui/Badge";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { InfoTip } from "@/components/ui/InfoTip";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { daysLabel, stepsLabel, type QuoteFollowUpSettings } from "@/lib/quote-follow-up";
import { toneStyle, type Tone } from "@/lib/tone";
import { EditSection, SectionCard } from "./Settings";

function Editor({ settings }: { settings: QuoteFollowUpSettings }) {
  const [enabled, setEnabled] = useState(settings.enabled);
  const [client, setClient] = useState(settings.client_reminders);
  const limits = settings.options.limits;
  const variables = settings.options.variables.map((name) => `{{${name}}}`).join(", ");
  return (
    <div className="grid gap-5">
      <section className="grid gap-3 rounded-tile border border-line p-4">
        <SwitchField label="Seguimiento automático al enviar una cotización" name="enabled" checked={enabled} onCheckedChange={setEnabled} hint="Al enviarla, se programa una actividad para el asesor en cada paso. Apagado, nadie recibe recordatorios y las cadencias en curso esperan." />
        <div className="grid gap-3 sm:grid-cols-3">
          <TextField label="Primer paso (días después del envío)" name="first_days" type="number" inputMode="numeric" min={limits.first_days[0]} max={limits.first_days[1]} required defaultValue={settings.first_days} />
          <TextField label="Días entre pasos" name="repeat_days" type="number" inputMode="numeric" min={limits.repeat_days[0]} max={limits.repeat_days[1]} required defaultValue={settings.repeat_days} />
          <TextField label="Pasos como máximo" name="max_steps" type="number" inputMode="numeric" min={limits.max_steps[0]} max={limits.max_steps[1]} required defaultValue={settings.max_steps} />
        </div>
      </section>
      <section className="grid gap-3 rounded-tile border border-line p-4">
        <SwitchField label="Enviar también un recordatorio al cliente" name="client_reminders" checked={client} onCheckedChange={setClient} hint="Es un mensaje de servicio: el cliente pidió la cotización, así que no lo filtra la baja de marketing. Sale solo en tu horario de atención." />
        {client && (
          <>
            <ChoiceGroup label="Si no la vio" name="unseen_channel" options={settings.options.unseen_channel} defaultValue={settings.unseen_channel} hint="Lo más probable es que no le llegara: conviene otro canal." />
            <TextArea label="Mensaje si no la vio" name="unseen_message" rows={4} maxLength={1000} required defaultValue={settings.unseen_message} />
            <ChoiceGroup label="Si la vio y no responde" name="seen_channel" options={settings.options.seen_channel} defaultValue={settings.seen_channel} hint="Ya sabe que existe: conviene el canal por el que la recibió." />
            <TextArea label="Mensaje si la vio y no responde" name="seen_message" rows={4} maxLength={1000} required defaultValue={settings.seen_message} />
            <p className="text-[12px] text-fg-3">Puedes usar {variables}.</p>
          </>
        )}
        {!client && (
          <>
            <input type="hidden" name="unseen_channel" value={settings.unseen_channel} />
            <input type="hidden" name="seen_channel" value={settings.seen_channel} />
          </>
        )}
      </section>
    </div>
  );
}

function Tile({ icon: Icon, tone, title, value, detail }: { icon: typeof Repeat; tone: Tone; title: string; value: string; detail: string }) {
  return (
    <div style={toneStyle(tone)} className="lift group rounded-tile border border-[color-mix(in_srgb,var(--tint)_22%,transparent)] bg-[color-mix(in_srgb,var(--tint)_6%,var(--surface))] p-4">
      <span className="grid h-10 w-10 place-items-center rounded-xl bg-[var(--tint)] text-white shadow-[0_8px_18px_-10px_var(--tint)] transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110">
        <Icon size={18} />
      </span>
      <span className="mt-3 block text-[12.5px] font-semibold text-fg-2">{title}</span>
      <b className="block text-[16px] text-fg">{value}</b>
      <p className="mt-0.5 text-[12.5px] text-fg-3">{detail}</p>
    </div>
  );
}

function Message({ icon: Icon, tone, title, channel, text, on }: { icon: typeof Repeat; tone: Tone; title: string; channel: string; text: string; on: boolean }) {
  return (
    <div style={toneStyle(on ? tone : "mute")} className="lift rounded-tile border border-line bg-surface p-4">
      <span className="flex items-center justify-between gap-2">
        <b className="flex items-center gap-2 text-[13.5px] font-semibold text-fg">
          <Icon size={16} className="text-[var(--tint)]" />
          {title}
        </b>
        <Badge tone={on ? tone : "mute"}>{on ? channel : "Sin recordatorio"}</Badge>
      </span>
      <p className="mt-2 line-clamp-4 whitespace-pre-line text-[12.5px] text-fg-2">{text}</p>
    </div>
  );
}

export function QuoteFollowUpSettingsCard({ settings, index }: { settings: QuoteFollowUpSettings; index: number }) {
  const channelLabel = (options: { value: string; label: string }[], value: string) => options.find((option) => option.value === value)?.label ?? value;
  const total = settings.first_days + settings.repeat_days * (settings.max_steps - 1);
  return (
    <SectionCard
      index={index}
      icon={Repeat}
      title="Seguimiento de cotizaciones"
      updated={settings.updated_at}
      action={
        <span className="flex items-center gap-1">
          <InfoTip label="Cuándo se detiene">La cadencia arranca sola al enviar la cotización y vuelve a empezar si la reenvías. Se detiene sola cuando el cliente responde por la bandeja, cuando la cotización se aprueba, rechaza o vence, o cuando el asesor registra una actividad con el cliente. El asesor también puede pausarla o cortarla desde la cotización.</InfoTip>
          {settings.can_manage && (
            <EditSection section="quote-follow-up" version={settings.lock_version} title="Seguimiento de cotizaciones" description="Plazos de la cadencia y, si quieres, el recordatorio al cliente según si vio o no la propuesta." action={updateQuoteFollowUp}>
              <Editor settings={settings} />
            </EditSection>
          )}
        </span>
      }
    >
      <div className="grid gap-3 sm:grid-cols-3">
        <Tile icon={Repeat} tone={settings.enabled ? "ok" : "mute"} title="Seguimiento automático" value={settings.enabled ? "Encendido" : "Apagado"} detail={settings.enabled ? "Arranca al enviar la cotización" : "Las cotizaciones enviadas no se siguen solas"} />
        <Tile icon={CalendarClock} tone="t1" title="Cadencia" value={`${stepsLabel(settings.max_steps)} en ${daysLabel(total)}`} detail={`Primero a los ${daysLabel(settings.first_days)}${settings.max_steps > 1 ? `, luego cada ${daysLabel(settings.repeat_days)}` : ""}`} />
        <Tile icon={BellRing} tone={settings.client_reminders ? "t2" : "mute"} title="Recordatorio al cliente" value={settings.client_reminders ? "Activado" : "Solo actividades"} detail={settings.client_reminders ? "Además de la actividad del asesor" : "El asesor decide cómo contactarlo"} />
      </div>
      <div className="mt-4 grid gap-3 lg:grid-cols-2">
        <Message icon={EyeOff} tone="warn" title="Si no la vio" channel={channelLabel(settings.options.unseen_channel, settings.unseen_channel)} text={settings.unseen_message} on={settings.client_reminders} />
        <Message icon={MessageCircleQuestion} tone="t1" title="Si la vio y no responde" channel={channelLabel(settings.options.seen_channel, settings.seen_channel)} text={settings.seen_message} on={settings.client_reminders} />
      </div>
      <p className="mt-3 flex items-center gap-2 text-[12.5px] text-fg-3">
        <ShieldCheck size={14} className="flex-none" />
        Mensaje de {settings.purpose.toLowerCase()}, fijado por el tipo de recordatorio: no lo filtra la baja de marketing. Sale en tu horario de atención ({settings.business_hours.summary}).
      </p>
      {settings.client_reminders && settings.mail_from_platform && (
        <p className="mt-3 flex items-center gap-2 rounded-[12px] bg-[color-mix(in_srgb,var(--warn)_12%,var(--surface))] px-3 py-2 text-[12.5px] text-fg">
          <Mail size={15} className="flex-none text-warn" />
          Aún no conectas el correo de tu agencia: los recordatorios por correo salen desde la cuenta de la plataforma con el nombre de tu agencia, y las respuestas llegan a tu correo.
        </p>
      )}
      {settings.client_reminders && !settings.whatsapp_ready && (settings.unseen_channel !== "email" || settings.seen_channel === "whatsapp") && (
        <p className="mt-3 flex items-center gap-2 rounded-[12px] bg-[color-mix(in_srgb,var(--warn)_12%,var(--surface))] px-3 py-2 text-[12.5px] text-fg">
          <ShieldAlert size={15} className="flex-none text-warn" />
          WhatsApp no está conectado: cuando toque ese canal, el recordatorio sale por correo.
        </p>
      )}
    </SectionCard>
  );
}
