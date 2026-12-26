"use client";

import { SlidersHorizontal } from "lucide-react";
import { useState } from "react";
import { saveLeadSettings } from "@/app/(backoffice)/crm/leads/actions";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { PanelAction } from "@/components/ui/PanelAction";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { formatDateTime } from "@/lib/format";
import type { IntentSignalKey, LeadSettings } from "@/lib/leads";
import type { StepResult } from "@/lib/server/resource";
import { FormSection } from "./LeadFields";

const initial: StepResult = { message: null, done: false };

const INTENT_TIPS: Record<IntentSignalKey, string> = {
  travel: "Suma completo si viaja en 30 días o menos y va bajando hasta los 240 días; sin fecha no suma.",
  group: "Suma completo desde 8 pasajeros, algo menos desde 5, 3 y 2.",
  returning: "Suma completo si el correo o el teléfono coinciden con un cliente de la agencia.",
  ticket: "Compara la venta típica ganada al destino pedido con la de toda la agencia en los últimos dos años.",
  source: "Suma completo si llegó por referido o llamada entrante, las fuentes que más convierten.",
};

function SettingsFields({ settings }: { settings: LeadSettings }) {
  const { values, defaults, limits } = settings;
  const [alerts, setAlerts] = useState(values.sla_enabled);
  const [escalate, setEscalate] = useState(values.escalate);

  return (
    <>
      <input type="hidden" name="lock_version" value={settings.lock_version} />
      <FormSection title="Al registrar una consulta">
        <ChoiceGroup
          label="Datos obligatorios"
          name="capture_mode"
          options={settings.options.capture_mode}
          defaultValue={values.capture_mode}
          hint="Con lo mínimo, quien atiende el teléfono guarda el contacto en segundos y la consulta queda sin clasificar hasta que alguien complete canal, fuente e interés. Para calificarla siempre hacen falta los tres."
        />
      </FormSection>
      <FormSection title="Primera respuesta">
        <SwitchField label="Avisar cuando una consulta pasa el plazo" hint="Llega a la campana: a la coordinación si nadie lo asignó, al asesor si no lo contactó." name="sla_enabled" checked={alerts} onCheckedChange={setAlerts} />
        <div className="grid grid-cols-2 gap-3">
          <TextField
            label="Plazo para despachar (min)"
            name="dispatch_minutes"
            type="number"
            min={limits.min}
            max={limits.max}
            required
            defaultValue={values.dispatch_minutes}
            tip={<p>Desde que la consulta entra hasta que alguien la toma o la asigna. Si se vence, avisa a la administración y la gerencia. Por defecto {defaults.dispatch_minutes} min.</p>}
          />
          <TextField
            label="Plazo para el primer contacto (min)"
            name="response_minutes"
            type="number"
            min={limits.min}
            max={limits.max}
            required
            defaultValue={values.response_minutes}
            tip={<p>Desde que se asigna hasta la primera llamada, mensaje o reunión registrada. Por defecto {defaults.response_minutes} min, las mismas 2 horas de la actividad de primer contacto.</p>}
          />
        </div>
        <SwitchField label="Avisar al jefe al doble del plazo" hint="Al líder del equipo de ventas del asesor; si no tiene equipo, a la gerencia." name="escalate" checked={escalate} onCheckedChange={setEscalate} />
      </FormSection>
      <FormSection title="Plazos por canal">
        <p className="-mt-1 text-[12.5px] text-fg-3">Un WhatsApp espera respuesta en minutos; un formulario web tolera más. Deja vacío para usar los plazos de arriba. El plazo del canal vale para los dos relojes.</p>
        <div className="grid grid-cols-2 gap-3">
          {settings.options.channels.map((channel) => (
            <TextField key={channel.code} label={`${channel.label} (min)`} name={`channel_minutes.${channel.code}`} type="number" min={limits.min} max={limits.max} defaultValue={values.channel_minutes[channel.code] ?? ""} placeholder="General" />
          ))}
        </div>
      </FormSection>
      <FormSection title="Puntaje de intención">
        <p className="-mt-1 text-[12.5px] text-fg-3">
          Cuánto suma cada señal, de 0 a {limits.max_weight}. El puntaje mide qué tan cerca está la persona de comprar, no qué tan completo está el formulario, y ordena la cola comercial. La suma se corta en 100.
        </p>
        <div className="grid grid-cols-2 gap-3">
          {settings.options.intent_signals.map((signal) => (
            <TextField
              key={signal.key}
              label={signal.label}
              name={`intent_weights.${signal.key}`}
              type="number"
              min={0}
              max={limits.max_weight}
              required
              defaultValue={values.intent_weights[signal.key]}
              tip={<p>{INTENT_TIPS[signal.key]} Por defecto {defaults.intent_weights[signal.key]}.</p>}
            />
          ))}
        </div>
      </FormSection>
      {settings.updated_at && (
        <p className="text-[12px] text-fg-3">
          Último cambio {formatDateTime(settings.updated_at, false)}
          {settings.updated_by ? ` · ${settings.updated_by}` : ""}
        </p>
      )}
    </>
  );
}

export function LeadSettingsAction({ settings }: { settings: LeadSettings }) {
  if (!settings.can.manage) return null;

  return (
    <PanelAction<StepResult>
      label="Ajustes"
      icon={<SlidersHorizontal size={16} />}
      title="Ajustes de consultas"
      description="Qué se pide al registrar una consulta, en cuánto tiempo debe asignarse y contactarse, y cómo se calcula el puntaje de intención."
      submitLabel="Guardar ajustes"
      action={saveLeadSettings}
      initial={initial}
      testId="lead-settings"
      successToast="Ajustes de consultas guardados"
      help="/crm/leads"
    >
      {() => <SettingsFields settings={settings} />}
    </PanelAction>
  );
}
