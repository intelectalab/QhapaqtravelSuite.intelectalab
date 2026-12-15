"use client";

import { SlidersHorizontal } from "lucide-react";
import { useState } from "react";
import { saveLeadSettings } from "@/app/(backoffice)/crm/leads/actions";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { PanelAction } from "@/components/ui/PanelAction";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { formatDateTime } from "@/lib/format";
import type { LeadSettings } from "@/lib/leads";
import type { StepResult } from "@/lib/server/resource";
import { FormSection } from "./LeadFields";

const initial: StepResult = { message: null, done: false };

function SettingsFields({ settings }: { settings: LeadSettings }) {
  const { values, defaults, limits } = settings;
  const [alerts, setAlerts] = useState(values.sla_enabled);
  const [escalate, setEscalate] = useState(values.escalate);

  return (
    <>
      <input type="hidden" name="lock_version" value={settings.lock_version} />
      <FormSection title="Al registrar un lead">
        <ChoiceGroup
          label="Datos obligatorios"
          name="capture_mode"
          options={settings.options.capture_mode}
          defaultValue={values.capture_mode}
          hint="Con lo mínimo, quien atiende el teléfono guarda el contacto en segundos y el lead queda sin clasificar hasta que alguien complete canal, fuente e interés. Para calificarlo siempre hacen falta los tres."
        />
      </FormSection>
      <FormSection title="Primera respuesta">
        <SwitchField label="Avisar cuando un lead pasa el plazo" hint="Llega a la campana: a la coordinación si nadie lo asignó, al asesor si no lo contactó." name="sla_enabled" checked={alerts} onCheckedChange={setAlerts} />
        <div className="grid grid-cols-2 gap-3">
          <TextField
            label="Plazo para despachar (min)"
            name="dispatch_minutes"
            type="number"
            min={limits.min}
            max={limits.max}
            required
            defaultValue={values.dispatch_minutes}
            tip={<p>Desde que el lead entra hasta que alguien lo toma o lo asigna. Si se vence, avisa a la administración y la gerencia. Por defecto {defaults.dispatch_minutes} min.</p>}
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
      title="Ajustes de leads"
      description="Qué se pide al registrar un lead y en cuánto tiempo debe despacharse y contactarse."
      submitLabel="Guardar ajustes"
      action={saveLeadSettings}
      initial={initial}
      testId="lead-settings"
      successToast="Ajustes de leads guardados"
      help="/crm/leads"
    >
      {() => <SettingsFields settings={settings} />}
    </PanelAction>
  );
}
