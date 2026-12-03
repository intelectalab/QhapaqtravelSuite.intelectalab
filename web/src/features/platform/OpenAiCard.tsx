"use client";

import { Bot, FileUp, Image as ImageIcon, KeyRound, PenLine, ShieldCheck, Sparkles, type LucideIcon } from "lucide-react";
import { saveOpenAi, testOpenAi } from "@/app/plataforma/(consola)/integraciones/inteligencia-artificial/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { ADMIN_INITIAL, type AdminActionState } from "@/lib/admin";
import { formatDateTime } from "@/lib/format";
import type { OpenAiSummary } from "@/lib/platform";
import type { Tone } from "@/lib/tone";

const STATUS: Record<OpenAiSummary["status"], { label: string; tone: Tone }> = {
  lista: { label: "Lista", tone: "ok" },
  con_error: { label: "Con error", tone: "bad" },
  sin_clave: { label: "Sin clave", tone: "mute" },
};

const FEATURES: { icon: LucideIcon; label: string; text: string; model: "text_model" | "image_model" }[] = [
  { icon: Bot, label: "Asistente de ventas", text: "Itinerarios, borradores de cotización, respuestas y resúmenes.", model: "text_model" },
  { icon: FileUp, label: "Importar catálogo", text: "Lee planillas, PDF y páginas web y propone los productos.", model: "text_model" },
  { icon: PenLine, label: "Contenido del sitio", text: "Descripciones, SEO, traducciones, relatos y artículos.", model: "text_model" },
  { icon: ImageIcon, label: "Imágenes", text: "Banners e imágenes para tours, blog e historias.", model: "image_model" },
];

function OpenAiFields({ openai }: { openai: OpenAiSummary }) {
  return (
    <>
      <TextField
        label="Clave de la API"
        name="api_key"
        type="password"
        revealable
        maxLength={300}
        autoComplete="new-password"
        spellCheck={false}
        icon={<KeyRound size={17} />}
        placeholder={openai.key_set ? `Guardada (${openai.key_hint}). Escribe una nueva para cambiarla.` : "Pega la clave que empieza con sk-"}
        hint="platform.openai.com → API keys. Se guarda cifrada y la probamos con OpenAI antes de guardarla."
      />
      <div className="grid gap-3 sm:grid-cols-2">
        <TextField label="Modelo de texto" name="text_model" defaultValue={openai.text_model} maxLength={80} spellCheck={false} hint={`Por defecto ${openai.defaults.text_model}.`} />
        <TextField label="Modelo de imágenes" name="image_model" defaultValue={openai.image_model} maxLength={80} spellCheck={false} hint={`Por defecto ${openai.defaults.image_model}.`} />
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <TextField label="Precio de entrada (USD / millón de tokens)" name="price_in" defaultValue={openai.price_in} inputMode="decimal" maxLength={10} hint="Según la tabla de precios de OpenAI para el modelo de texto." />
        <TextField label="Precio de salida (USD / millón de tokens)" name="price_out" defaultValue={openai.price_out} inputMode="decimal" maxLength={10} hint="Sirve para mostrar el costo de cada pedido en el uso de IA." />
      </div>
    </>
  );
}

function TestOpenAi({ openai }: { openai: OpenAiSummary }) {
  return (
    <PanelAction<AdminActionState>
      label="Probar"
      formId="openai-test"
      title="Probar la conexión con OpenAI"
      description="Le pedimos a OpenAI que confirme la clave y el acceso a los dos modelos. No consume créditos."
      submitLabel="Probar ahora"
      action={testOpenAi}
      initial={ADMIN_INITIAL}
      trigger={(open) => (
        <Button variant="secondary" size="sm" icon={<ShieldCheck size={15} />} onClick={open} disabled={!openai.key_set}>
          Probar
        </Button>
      )}
    >
      {() => <p className="text-[13px] text-fg-2">{openai.simulated ? "Las funciones de IA siguen en modo simulado en este servidor. La prueba confirma la clave igual, para dejarla lista." : "La prueba consulta los modelos guardados con la clave de KipuControl."}</p>}
    </PanelAction>
  );
}

export function OpenAiCard({ openai }: { openai: OpenAiSummary }) {
  const status = STATUS[openai.status];

  return (
    <div className="grid gap-5 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
      <SectionCard
        index={0}
        icon={Sparkles}
        title="OpenAI"
        updated={openai.checked_at}
        action={
          <EditSection section="openai" version={0} action={saveOpenAi} title="Conexión con OpenAI" description="Una sola cuenta de OpenAI de KipuControl atiende la IA de todas las agencias. Cada agencia consume su cupo mensual de pedidos y créditos.">
            <OpenAiFields openai={openai} />
          </EditSection>
        }
      >
        <FieldList
          fields={[
            { label: "Estado", value: <Badge tone={status.tone}>{status.label}</Badge> },
            { label: "Conector", value: openai.simulated ? <Badge tone="warn">Simulado</Badge> : "OpenAI API" },
            { label: "Clave de la API", value: openai.key_set ? <span className="font-mono text-[12.5px]">{openai.key_hint}</span> : "Sin configurar" },
            { label: "Modelo de texto", value: <span className="font-mono text-[12.5px]">{openai.text_model}</span> },
            { label: "Modelo de imágenes", value: <span className="font-mono text-[12.5px]">{openai.image_model}</span> },
            { label: "Precio por millón de tokens", value: `US$ ${openai.price_in} entrada · US$ ${openai.price_out} salida` },
            { label: "Última prueba", value: openai.checked_at ? <span className={openai.check_status === "ok" ? "text-ok" : "text-bad"}>{`${openai.check_status === "ok" ? "Correcta" : "Falló"} · ${formatDateTime(openai.checked_at)}`}</span> : "—" },
          ]}
        />
        {openai.check_status === "error" && openai.check_message && <p className="mt-3 rounded-xl bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] px-3.5 py-2.5 text-[12.5px] text-bad">{openai.check_message}</p>}
        {(openai.simulated || !openai.key_set) && (
          <p className="mt-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">
            {openai.simulated ? "El servidor usa el conector simulado: las agencias reciben respuestas de prueba. Puedes guardar y probar la clave desde ya; se usa cuando el servidor pase a OpenAI." : "Sin clave, las funciones de IA de las agencias muestran que todavía no están disponibles."}
          </p>
        )}
        <div className="mt-3 flex justify-end">
          <TestOpenAi openai={openai} />
        </div>
      </SectionCard>
      <Card className="lift">
        <TintCardTitle icon={Sparkles} title="Qué usa esta conexión" aside={<InfoTip>Los pedidos se envían sin guardarse en OpenAI. Cada resultado es un borrador que la agencia revisa antes de aplicarlo.</InfoTip>} />
        <ul className="mt-1 grid gap-2">
          {FEATURES.map((feature) => (
            <li key={feature.label} className="group flex items-start gap-3 rounded-xl border border-line-2 p-3 transition hover:border-line hover:bg-surface-2">
              <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-surface-2 text-accent transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110">
                <feature.icon size={16} />
              </span>
              <span className="min-w-0">
                <span className="flex flex-wrap items-center gap-2 text-[13px] font-semibold">
                  {feature.label}
                  <span className="font-mono text-[11.5px] font-normal text-fg-3">{openai[feature.model]}</span>
                </span>
                <span className="block text-[12.5px] text-fg-2">{feature.text}</span>
              </span>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  );
}
