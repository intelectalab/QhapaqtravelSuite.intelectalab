"use client";

import { Globe2, PlugZap } from "lucide-react";
import { useState } from "react";
import { saveOtaPlatform, testOtaPlatform } from "@/app/plataforma/(consola)/integraciones/otas/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { FieldList } from "@/components/ui/Details";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { CodeSnippet } from "@/features/channels/ChannelUi";
import { ADMIN_INITIAL, type AdminActionState } from "@/lib/admin";
import { formatDateTime } from "@/lib/format";
import type { OtaPlatformChannel, OtaPlatformSummary } from "@/lib/ota-settlements";
import type { Tone } from "@/lib/tone";

const STATE_TONE: Record<OtaPlatformChannel["state"], Tone> = { activa: "ok", incompleta: "warn", sin_configurar: "mute" };

const CREDENTIALS: Record<OtaPlatformChannel["credentials"], string> = {
  agencia: "Cada agencia usa su propia clave de operador.",
  plataforma: "Una sola cuenta de la plataforma atiende a todas las agencias.",
  emitida: "Cada agencia emite su token y se lo entrega a la OTA.",
};

function ChannelFields({ channel, modes }: { channel: OtaPlatformChannel; modes: Record<string, string> }) {
  const [enabled, setEnabled] = useState(channel.enabled);
  return (
    <>
      <input type="hidden" name="ota" value={channel.ota} />
      <SwitchField label={`Ofrecer ${channel.label} a las agencias`} name="enabled" checked={enabled} onCheckedChange={setEnabled} hint="Apagada, las agencias la ven «Sin configurar» y la OTA no puede consultar ni reservar." />
      <SelectField label="Ambiente" name="mode" defaultValue={channel.mode} options={Object.entries(modes).map(([value, label]) => ({ value, label }))} hint="Usa pruebas hasta que la OTA certifique la conexión." />
      {channel.fields.map((field) => (
        <TextField key={field.field} label={field.label} name={`secret_${field.field}`} type="password" revealable autoComplete="new-password" placeholder={field.set ? `Guardada (${field.hint}). Escribe solo para cambiarla.` : undefined} hint="Se guarda cifrada y nunca se vuelve a mostrar." />
      ))}
    </>
  );
}

function TestAction({ channel }: { channel: OtaPlatformChannel }) {
  return (
    <PanelAction<AdminActionState>
      label="Probar"
      formId={`probar-${channel.ota}`}
      title={`Probar ${channel.label}`}
      description="Se llama a la API de la OTA con la cuenta de la plataforma. El resultado queda en la auditoría."
      submitLabel="Probar ahora"
      action={testOtaPlatform}
      initial={ADMIN_INITIAL}
      successToast={(state) => state.message ?? "La OTA aceptó las credenciales."}
      trigger={(open) => <Button size="sm" variant="secondary" icon={<PlugZap size={14} />} onClick={open} disabled={!channel.enabled}>Probar</Button>}
    >
      {() => <input type="hidden" name="ota" value={channel.ota} />}
    </PanelAction>
  );
}

export function OtaPlatformCards({ summary }: { summary: OtaPlatformSummary }) {
  return (
    <div className="grid gap-5 xl:grid-cols-3">
      {summary.otas.map((channel, index) => (
        <SectionCard
          key={channel.ota}
          index={index}
          icon={Globe2}
          title={channel.label}
          action={
            <EditSection section={`ota_${channel.ota}`} version={0} action={saveOtaPlatform} title={channel.label} description={channel.activation}>
              <ChannelFields channel={channel} modes={summary.modes} />
            </EditSection>
          }
        >
          <FieldList
            fields={[
              { label: "Estado", value: <Badge tone={STATE_TONE[channel.state]}>{channel.state_label}</Badge> },
              { label: "Protocolo", value: channel.protocol },
              { label: "Credenciales", value: CREDENTIALS[channel.credentials] },
              { label: "Ambiente", value: summary.modes[channel.mode] ?? channel.mode },
              { label: "Última prueba", value: channel.last_test ? `${channel.last_test.ok ? "Aceptada" : "Rechazada"} · ${formatDateTime(channel.last_test.at)}` : "Sin probar" },
            ]}
          />
          <div className="mt-3">
            <span className="mb-1.5 block text-[12px] font-semibold text-fg-3">Dirección que se registra en la OTA</span>
            <CodeSnippet code={channel.endpoint} />
          </div>
          {channel.ota === "getyourguide" && (
            <div className="mt-3 flex justify-end">
              <TestAction channel={channel} />
            </div>
          )}
        </SectionCard>
      ))}
    </div>
  );
}
