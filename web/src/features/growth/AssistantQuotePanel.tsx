"use client";

import { Calculator, FileText, TriangleAlert } from "lucide-react";
import { useActionState, useEffect, useState, useTransition } from "react";
import { assistantQuote, assistantQuoteClients, type AssistantQuoteClient, type AssistantQuoteState } from "@/app/(backoffice)/asistente/actions";
import { Button } from "@/components/ui/Button";
import { DateField } from "@/components/ui/DateField";
import { InfoTip } from "@/components/ui/InfoTip";
import { SelectField } from "@/components/ui/SelectField";
import { SidePanel } from "@/components/ui/SidePanel";
import { TextField } from "@/components/ui/TextField";
import { formatDate, formatMoney } from "@/lib/format";
import type { AiRequest } from "@/lib/growth";

const initial: AssistantQuoteState = { message: null, plan: null, skipped: [], currency: "PEN" };

const CURRENCIES = [
  { value: "PEN", label: "Soles" },
  { value: "USD", label: "Dólares" },
];

function tomorrow(): string {
  const date = new Date(Date.now() + 86_400_000);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

function Plan({ state }: { state: AssistantQuoteState }) {
  const plan = state.plan;
  return (
    <div className="flex flex-col gap-3">
      {plan?.pricing && (
        <div data-testid="assistant-quote-totals" className="flex items-center justify-between rounded-xl bg-[color-mix(in_srgb,var(--violet)_8%,var(--surface))] px-3.5 py-3">
          <span className="inline-flex items-center gap-1.5 text-[12.5px] text-fg-2">
            {plan.lines.length} {plan.lines.length === 1 ? "servicio con tarifa" : "servicios con tarifa"}
            <InfoTip label="De dónde salen los montos">Los calcula el motor de tarifas de la cotización, igual que al armarla a mano: tarifa vigente para la fecha y el tipo de cliente, temporada, reglas y el IGV de la agencia. El asistente solo eligió los servicios.</InfoTip>
          </span>
          <span className="text-right">
            <span className="block font-mono text-[15px] font-bold">{formatMoney(plan.pricing.totals.grand_total, state.currency)}</span>
            {plan.pricing.totals.margin_pct !== null && <span className="block text-[11.5px] text-fg-3">Margen {plan.pricing.totals.margin_pct} %</span>}
          </span>
        </div>
      )}
      {state.skipped.length > 0 && (
        <section className="rounded-xl border border-[color-mix(in_srgb,var(--warn)_35%,var(--line))] bg-[color-mix(in_srgb,var(--warn)_7%,var(--surface))] p-3.5">
          <p className="flex items-center gap-2 text-[13px] font-semibold">
            <TriangleAlert size={15} className="text-warn" />
            Quedan fuera por no tener tarifa
          </p>
          <ul className="mt-2 grid gap-1.5">
            {state.skipped.map((line) => (
              <li key={`${line.product_code}-${line.date}`} className="text-[12.5px] text-fg-2">
                <b className="font-semibold">{line.name}</b> · {formatDate(line.date)}
                <span className="block text-fg-3">{line.reason}</span>
              </li>
            ))}
          </ul>
          <p className="mt-2 text-[12px] text-fg-3">Quedan anotados en la cotización para que los agregues a mano si hace falta.</p>
        </section>
      )}
    </div>
  );
}

export function AssistantQuoteButton({ request }: { request: AiRequest }) {
  const [open, setOpen] = useState(false);
  const [clients, setClients] = useState<AssistantQuoteClient[] | null>(null);
  const [loading, startLoading] = useTransition();
  const [state, run, pending] = useActionState(assistantQuote, initial);
  const pax = request.draft?.pax ?? 2;

  useEffect(() => {
    if (!open || clients !== null) return;
    startLoading(async () => setClients((await assistantQuoteClients()) ?? []));
  }, [open, clients]);

  return (
    <>
      <Button type="button" size="sm" variant="primary" icon={<FileText size={14} />} onClick={() => setOpen(true)} data-testid="assistant-build-quote" title="Crea una cotización en borrador con los servicios del borrador y las tarifas vigentes">
        Armar cotización
      </Button>
      <SidePanel
        open={open}
        onOpenChange={setOpen}
        title="Armar cotización"
        description="Se crea en borrador con los servicios del catálogo que propuso el asistente. La revisas y ajustas antes de enviarla."
        footer={
          <>
            <Button type="submit" form={`assistant-quote-${request.id}`} name="step" value="preview" size="sm" variant="secondary" icon={<Calculator size={14} />} disabled={pending}>
              Ver montos
            </Button>
            <Button type="submit" form={`assistant-quote-${request.id}`} name="step" value="create" size="sm" variant="primary" icon={<FileText size={14} />} disabled={pending} data-testid="assistant-quote-create">
              Crear cotización
            </Button>
          </>
        }
      >
        <form id={`assistant-quote-${request.id}`} action={run} className="flex flex-col gap-4">
          <input type="hidden" name="id" value={request.id} />
          <SelectField label="Cliente" name="client_code" options={(clients ?? []).map((client) => ({ value: client.code, label: client.name, hint: client.code }))} placeholder={loading ? "Cargando clientes…" : "Elegir cliente"} searchable />
          <TextField label="Título" name="title" defaultValue={request.draft?.title ?? ""} maxLength={200} />
          <div className="grid grid-cols-2 gap-3">
            <DateField label="Inicio del viaje" name="travel_from" defaultValue={tomorrow()} disablePast />
            <TextField label="Pasajeros" name="pax" type="number" min={1} max={99} defaultValue={String(pax)} />
          </div>
          <SelectField label="Moneda" name="currency" options={CURRENCIES} defaultValue="PEN" />
          {state.message && <p className="text-[12.5px] text-bad">{state.message}</p>}
          <Plan state={state} />
        </form>
      </SidePanel>
    </>
  );
}
