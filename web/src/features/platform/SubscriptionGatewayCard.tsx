"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { CircleCheck, CircleSlash, CreditCard, Loader2, PlugZap, Repeat } from "lucide-react";
import { useState, useTransition } from "react";
import { saveSubscriptionGateway, testSubscriptionGateway } from "@/app/plataforma/(consola)/configuracion/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { FieldList } from "@/components/ui/Details";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { cn } from "@/lib/cn";
import { formatDateTime } from "@/lib/format";
import type { SubscriptionGatewaySummary } from "@/lib/platform";
import type { Tone } from "@/lib/tone";

const STATUS: Record<SubscriptionGatewaySummary["status"], { label: string; tone: Tone }> = {
  encendido: { label: "Encendido", tone: "ok" },
  incompleto: { label: "Faltan datos", tone: "warn" },
  apagado: { label: "Apagado", tone: "mute" },
};

function GatewayFields({ gateway }: { gateway: SubscriptionGatewaySummary }) {
  const [provider, setProvider] = useState(gateway.provider ?? gateway.providers.find((item) => item.recurring)?.value ?? "culqi");
  const [enabled, setEnabled] = useState(gateway.enabled);
  const chosen = gateway.providers.find((item) => item.value === provider);
  const saved = provider === gateway.provider ? gateway.credentials : [];
  return (
    <>
      <ChoiceGroup label="Pasarela" name="provider" options={gateway.providers.map((item) => ({ value: item.value, label: item.label }))} defaultValue={provider} onChange={setProvider} hint={chosen?.how ?? undefined} />
      <ChoiceGroup label="Modo" name="mode" options={[{ value: "sandbox", label: "Prueba" }, { value: "produccion", label: "Producción" }]} defaultValue={gateway.mode} />
      {chosen?.fields.map((field) => {
        const current = saved.find((item) => item.field === field.key);
        return (
          <TextField
            key={`${provider}-${field.key}`}
            label={field.label}
            name={`credentials[${field.key}]`}
            type={field.secret ? "password" : "text"}
            revealable={field.secret}
            maxLength={500}
            autoComplete="off"
            spellCheck={false}
            placeholder={current?.set ? `Guardada (${current.hint}). Déjala vacía para mantenerla.` : undefined}
            hint={field.hint}
          />
        );
      })}
      <SwitchField label="Encender el cobro automático" name="enabled" checked={enabled && chosen?.recurring === true} onCheckedChange={setEnabled} disabled={chosen?.recurring !== true} hint={chosen?.recurring ? "Las facturas de las agencias se cobran con la tarjeta que registran en Suscripción y uso. Al guardar probamos la conexión." : "Esta pasarela todavía no puede cobrar tarjetas guardadas."} />
    </>
  );
}

function TestButton({ disabled }: { disabled: boolean }) {
  const [pending, start] = useTransition();
  const [message, setMessage] = useState<string | null>(null);
  return (
    <div className="mt-3 flex flex-wrap items-center gap-3">
      <Button variant="secondary" size="sm" disabled={disabled || pending} icon={pending ? <Loader2 size={14} className="animate-spin" /> : <PlugZap size={14} />} onClick={() => start(async () => setMessage((await testSubscriptionGateway()).message))}>
        Probar conexión
      </Button>
      {message && <span className="text-[12.5px] text-bad">{message}</span>}
    </div>
  );
}

export function SubscriptionGatewayCard({ gateway }: { gateway: SubscriptionGatewaySummary }) {
  const product = useProduct();
  const status = STATUS[gateway.status];
  const ready = gateway.credentials.length > 0 && gateway.credentials.every((item) => item.set);

  return (
    <div className="grid gap-5 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
      <SectionCard
        index={0}
        icon={CreditCard}
        title="Cobro de suscripciones"
        action={
          <EditSection section="subscription_gateway" version={0} action={saveSubscriptionGateway} title="Cobro de suscripciones" description={`La pasarela con la que ${product.name} cobra las facturas mensuales y anuales de las agencias. Las claves son de la cuenta de ${product.name}, no de las agencias.`}>
            <GatewayFields gateway={gateway} />
          </EditSection>
        }
      >
        <FieldList
          fields={[
            { label: "Estado", value: <Badge tone={status.tone}>{status.label}</Badge> },
            { label: "Pasarela", value: gateway.label ?? "Sin elegir" },
            { label: "Modo", value: gateway.mode === "produccion" ? "Producción" : "Prueba" },
            ...gateway.credentials.map((item) => ({ label: item.label, value: item.set ? <span className="font-mono text-[12.5px]">{item.hint}</span> : "Sin configurar" })),
            { label: "Última prueba", value: gateway.checked_at ? `${formatDateTime(gateway.checked_at)} · ${gateway.check_status === "ok" ? "correcta" : "falló"}` : "—" },
          ]}
        />
        {gateway.check_status === "error" && gateway.check_message && <p className="mt-3 rounded-xl bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] px-3.5 py-2.5 text-[12.5px] text-bad">{gateway.check_message}</p>}
        {gateway.status !== "encendido" && <p className="mt-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">Mientras esté apagado, las agencias no pueden registrar tarjeta y sus facturas se pagan con «Registrar pago manual».</p>}
        <TestButton disabled={!ready} />
      </SectionCard>
      <Card className="lift">
        <TintCardTitle icon={Repeat} title="Tarjetas guardadas por pasarela" />
        <ul className="mt-1 grid gap-2">
          {gateway.providers.map((item) => (
            <li key={item.value} className={cn("group flex items-start gap-3 rounded-xl border p-3 transition hover:bg-surface-2", item.value === gateway.provider ? "border-[color-mix(in_srgb,var(--ok)_40%,transparent)]" : "border-line-2 hover:border-line")}>
              <span className={cn("grid size-8 shrink-0 place-items-center rounded-lg bg-surface-2 transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110", item.recurring ? "text-ok" : "text-fg-3")}>
                {item.recurring ? <CircleCheck size={16} /> : <CircleSlash size={16} />}
              </span>
              <span className="min-w-0">
                <span className="flex items-center gap-2 text-[13px] font-semibold">
                  {item.label}
                  {item.value === gateway.provider && <Badge tone={status.tone}>{status.label}</Badge>}
                </span>
                <span className="block text-[12.5px] text-fg-2">{item.how}</span>
              </span>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  );
}
