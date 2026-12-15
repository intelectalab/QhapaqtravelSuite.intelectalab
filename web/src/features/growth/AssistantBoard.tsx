"use client";

import { Check, Copy, Eye, FileText, Gauge, MessageSquareText, PackagePlus, Reply, Route, Sparkles, Trash2, TriangleAlert, Wand2 } from "lucide-react";
import Link from "next/link";
import { useActionState, useState } from "react";
import { askAssistant, assistantRequest, assistantStep, type AssistantState } from "@/app/(backoffice)/asistente/actions";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/EmptyState";
import { JobPending, useJobWatch } from "@/components/ui/JobWatch";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SidePanel } from "@/components/ui/SidePanel";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle, TintTile } from "@/components/ui/Tinted";
import { cn } from "@/lib/cn";
import { formatDateTime, formatNumber } from "@/lib/format";
import { labelOptions, type AiApplyImpact, type AiRequest, type AiUsage } from "@/lib/growth";
import type { StepResult } from "@/lib/server/resource";
import { DraftBody, draftSummary } from "./AssistantDraft";
import { AssistantPackOffer } from "./AssistantPackOffer";
import { AssistantQuoteButton } from "./AssistantQuotePanel";
import { KpiRow, PlanNotice, StatusPill } from "./GrowthUi";

const initial: StepResult = { message: null, done: false };

export const STATUS_LABELS: Record<AiRequest["status"], string> = { pending: "Procesando", completed: "Listo para revisar", failed: "Falló", applied: "Aplicado", discarded: "Descartado" };

export const KIND_ICONS: Record<string, typeof Route> = { itinerary: Route, quote_draft: FileText, reply_draft: MessageSquareText, summary: Sparkles, product_import: PackagePlus };

const IMPORT_PATH = "/catalogo/importar";

export function AssistantPanel({ usage, sourceType, sourceCode }: { usage: AiUsage; sourceType?: string; sourceCode?: string }) {
  const [kind, setKind] = useState("itinerary");
  return (
    <PanelAction<AssistantState>
      label="Pedir al asistente"
      icon={<Wand2 size={16} />}
      variant="primary"
      formId={`asistente-${sourceCode ?? "libre"}`}
      title="Asistente de ventas"
      description="Describe el pedido del cliente. El asistente deja un borrador: nada se envía ni se confirma sin tu revisión."
      submitLabel="Preparar borrador"
      action={askAssistant}
      initial={{ ...initial, request: null }}
      testId="assistant-ask"
    >
      {() => (
        <>
          <SelectField label="Qué necesitas" name="kind" options={labelOptions(usage.kinds)} value={kind} onChange={setKind} />
          <div className="grid grid-cols-[1fr_1fr] gap-3">
            <SelectField label="Viene de" name="source_type" options={labelOptions(usage.sources)} defaultValue={sourceType ?? "quote"} clearable />
            <TextField label="Código" name="source_code" maxLength={40} defaultValue={sourceCode} placeholder="COT-2026-00191" hint="Opcional." />
          </div>
          <TextArea label="Pedido" name="prompt" rows={6} required minLength={8} maxLength={4000} placeholder="Pareja que quiere 4 días en Cusco en mayo, con Machu Picchu y un día de descanso." hint="No incluyas tarjetas, documentos ni contraseñas: se eliminan antes de enviar." />
          <p className="text-[12.5px] text-fg-3">
            {usage.limit === null ? "Tu plan no tiene cupo mensual de pedidos." : `Quedan ${formatNumber(usage.remaining ?? 0)} de ${formatNumber(usage.limit)} pedidos este mes.`}
          </p>
        </>
      )}
    </PanelAction>
  );
}

function ApplyConfirmation({ impact, onCancel, pending }: { impact: AiApplyImpact; onCancel: () => void; pending: boolean }) {
  const danger = impact.level === "danger";
  return (
    <div role="alert" className={cn("basis-full rounded-xl border px-3.5 py-3 text-[13px]", danger ? "border-bad/40 bg-bad/10" : "border-warn/40 bg-[color-mix(in_srgb,var(--warn)_10%,transparent)]")} data-testid="assistant-apply-confirm">
      <p className="flex items-start gap-2">
        <TriangleAlert size={16} className={cn("mt-0.5 flex-none", danger ? "text-bad" : "text-warn")} />
        <span>
          {impact.warning && <b className="block font-semibold text-bad">{impact.warning}</b>}
          {impact.message}
        </span>
      </p>
      <input type="hidden" name="confirm" value="1" />
      {danger && <input type="hidden" name="void_approval" value="1" />}
      <span className="mt-2.5 flex flex-wrap gap-2">
        <Button type="submit" name="step" value="apply" size="sm" variant="primary" className={danger ? "bg-bad hover:bg-bad/90" : undefined} icon={<Check size={14} />} disabled={pending}>
          {danger ? `Anular y crear la v${impact.new_version}` : `Crear la v${impact.new_version}`}
        </Button>
        <Button type="button" size="sm" variant="ghost" onClick={onCancel} disabled={pending}>
          Cancelar
        </Button>
      </span>
    </div>
  );
}

export function RequestActions({ request, returnPath, onReply }: { request: AiRequest; returnPath?: string; onReply?: (text: string) => void }) {
  const [state, run, pending] = useActionState(async (previous: StepResult, form: FormData) => {
    const next = await assistantStep(previous, form);
    if (next.done && form.get("reply") === "1" && request.text) onReply?.(request.text);
    return next;
  }, initial);
  const [copied, setCopied] = useState(false);
  const [confirming, setConfirming] = useState(false);
  if (request.status !== "completed") return null;
  const impact = request.apply_impact ?? null;
  return (
    <form action={run} className="flex flex-wrap items-center gap-2">
      <input type="hidden" name="id" value={request.id} />
      {returnPath && <input type="hidden" name="return_path" value={returnPath} />}
      {impact && !confirming ? (
        <Button type="button" size="sm" variant="primary" icon={<Check size={14} />} disabled={pending} onClick={() => setConfirming(true)} title={`Crea la v${impact.new_version} en borrador de la cotización`}>
          Aplicar a la cotización
        </Button>
      ) : (
        !impact && (
          <Button type="submit" name="step" value="apply" size="sm" variant="primary" icon={<Check size={14} />} disabled={pending} title={request.source?.type === "quote" ? "Anota la versión en borrador de la cotización" : "Marca el borrador como usado"}>
            {request.source?.type === "quote" ? "Aplicar a la cotización" : "Usar borrador"}
          </Button>
        )
      )}
      {onReply && request.text && request.source?.type === "conversation" && (
        <Button type="submit" name="reply" value="1" size="sm" variant="primary" icon={<Reply size={14} />} disabled={pending} title="Pega el borrador en la respuesta de la conversación para que lo revises y lo envíes">
          Responder
        </Button>
      )}
      {request.text && (
        <Button
          type="button"
          size="sm"
          variant="secondary"
          icon={<Copy size={14} />}
          onClick={() => {
            void navigator.clipboard.writeText(request.text ?? "");
            setCopied(true);
          }}
        >
          {copied ? "Copiado" : "Copiar"}
        </Button>
      )}
      <Button type="submit" name="step" value="discard" size="sm" variant="ghost" icon={<Trash2 size={14} />} disabled={pending}>
        Descartar
      </Button>
      {impact && confirming && <ApplyConfirmation impact={impact} onCancel={() => setConfirming(false)} pending={pending} />}
      {state.message && <p className="basis-full text-[12px] text-bad">{state.message}</p>}
    </form>
  );
}

const SOURCE_PATHS: Record<string, string> = { quote: "/cotizaciones/", lead: "/crm/leads/" };

function SourceTag({ source }: { source: AiRequest["source"] }) {
  if (!source?.code) return null;
  const base = SOURCE_PATHS[source.type];
  const label = `${source.label} ${source.code}`;
  return base ? (
    <Link href={`${base}${encodeURIComponent(source.code)}`} className="font-mono text-[11.5px] font-normal text-fg-3 hover:text-[var(--violet)] hover:underline">
      {label}
    </Link>
  ) : (
    <span className="font-mono text-[11.5px] font-normal text-fg-3">{label}</span>
  );
}

export function RequestCard({ request: initialRequest, index, returnPath, onReply, inline = false }: { request: AiRequest; index: number; returnPath?: string; onReply?: (text: string) => void; inline?: boolean }) {
  const [fresh, setFresh] = useState<AiRequest | null>(null);
  const request = fresh && fresh.id === initialRequest.id && initialRequest.status === "pending" ? fresh : initialRequest;
  useJobWatch(request.status === "pending", {
    check: async () => {
      const next = await assistantRequest(request.id);
      if (next && next.status !== "pending") setFresh(next);
      return next ? { status: next.status, error: next.error } : null;
    },
    running: (status) => status === "pending",
  });
  const Icon = KIND_ICONS[request.kind] ?? Sparkles;
  const [open, setOpen] = useState(false);
  const title = request.draft?.title || request.kind_label;
  const summary = draftSummary(request);
  const viewable = Boolean(request.draft || request.text);
  const meta = `${formatDateTime(request.created_at)} · ${formatNumber(request.tokens_in + request.tokens_out)} tokens`;
  const imported = request.kind === "product_import";
  const actions = imported ? (
    <Button href={IMPORT_PATH} size="sm" variant="primary" icon={<PackagePlus size={14} />}>
      Revisar en Catálogo
    </Button>
  ) : (
    <div className="flex flex-wrap items-start gap-2">
      {request.can_build_quote && <AssistantQuoteButton request={request} />}
      {request.quote_code && (
        <Button href={`/cotizaciones/${encodeURIComponent(request.quote_code)}`} size="sm" variant="secondary" icon={<FileText size={14} />}>
          Ver cotización {request.quote_code}
        </Button>
      )}
      <RequestActions request={request} returnPath={returnPath} onReply={onReply} />
    </div>
  );
  return (
    <li style={{ animationDelay: `${index * 50}ms` }} className={cn("lift animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] rounded-tile border border-line bg-surface p-4", request.status === "discarded" && "opacity-70")}>
      <div className="flex items-start gap-3">
        <span className="grid h-10 w-10 flex-none place-items-center rounded-xl bg-[color-mix(in_srgb,var(--violet)_14%,transparent)] text-[var(--violet)]">
          <Icon size={18} />
        </span>
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <p className="flex flex-wrap items-baseline gap-x-2 text-[12px] font-semibold text-fg-3">
              {request.kind_label}
              <SourceTag source={request.source} />
            </p>
            <StatusPill status={request.status} label={STATUS_LABELS[request.status]} />
          </div>
          {viewable ? (
            <button type="button" onClick={() => setOpen((value) => !value)} className="mt-0.5 block text-left text-[15px] font-semibold leading-snug transition hover:text-[var(--violet)]" aria-expanded={open}>
              {title}
            </button>
          ) : (
            <p className="mt-0.5 text-[15px] font-semibold leading-snug">{title}</p>
          )}
          {summary && <p className="mt-1 text-[12.5px] text-fg-2">{summary}</p>}
          {request.status === "pending" && (
            <JobPending title="El asistente está preparando el borrador" className="mt-2">
              Suele tardar menos de un minuto. Puedes seguir trabajando: el borrador aparece aquí solo.
            </JobPending>
          )}
          {request.error && <p className="mt-2 text-[12.5px] text-bad">{request.error}</p>}
          <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
            <span className="text-[11.5px] text-fg-3">{meta}</span>
            {viewable && (
              <Button type="button" size="sm" variant={request.status === "completed" ? "primary" : "secondary"} icon={<Eye size={14} />} onClick={() => setOpen((value) => !value)}>
                {inline && open ? "Ocultar borrador" : "Ver borrador"}
              </Button>
            )}
          </div>
        </div>
      </div>
      {inline && open && (
        <div className="mt-4 border-t border-line pt-4">
          <DraftBody request={request} />
        </div>
      )}
      {inline && request.status === "completed" && (
        <div className="mt-3 flex justify-end">
          {actions}
        </div>
      )}
      {!inline && (
        <SidePanel
          open={open}
          onOpenChange={setOpen}
          size="large"
          title={title}
          description={`${request.kind_label} · ${meta}`}
          subheader={
            <p className="text-[12.5px] text-fg-2">
              <span className="font-semibold text-fg">Pedido: </span>
              {request.prompt}
            </p>
          }
          footer={request.status === "completed" ? actions : <StatusPill status={request.status} label={STATUS_LABELS[request.status]} />}
        >
          <DraftBody request={request} />
        </SidePanel>
      )}
    </li>
  );
}

export function usagePct(used: number, pct: number): string {
  if (used > 0 && pct < 1) return "< 1 %";
  return `${Math.round(pct)} %`;
}

export function AssistantBoard({ usage }: { usage: AiUsage }) {
  const pct = Math.min(100, usage.pct);
  return (
    <>
      <PlanNotice enabled={usage.enabled} feature="El asistente de ventas con IA" />
      <AssistantPackOffer usage={usage} />
      <KpiRow>
        <TintTile icon={Gauge} label="Cupo del mes" value={usage.limit === null ? formatNumber(usage.used) : `${formatNumber(usage.used)} / ${formatNumber(usage.limit)}`} note={usage.warning ? "Más del 80 % usado" : `Plan ${usage.plan}`} info={<p>Pedidos de IA de toda la agencia en el mes, incluido el importador de productos. El cupo lo fija el plan; al llegar a él se pausan hasta el mes siguiente.</p>} />
        <TintTile icon={Route} label="Itinerarios" value={usage.by_kind.itinerary ?? 0} info={<p>Itinerarios día por día pedidos este mes.</p>} />
        <TintTile icon={FileText} label="Borradores de cotización" value={usage.by_kind.quote_draft ?? 0} info={<p>Propuestas con productos del catálogo pedidas este mes.</p>} />
        <TintTile icon={MessageSquareText} label="Respuestas y resúmenes" value={(usage.by_kind.reply_draft ?? 0) + (usage.by_kind.summary ?? 0)} info={<p>Borradores de respuesta al cliente y resúmenes de conversaciones pedidos este mes.</p>} />
      </KpiRow>
      <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
        <Card>
          <TintCardTitle icon={Sparkles} title="Tus últimos pedidos" aside={<AssistantPanel usage={usage} />} />
          {usage.recent.length === 0 ? (
            <EmptyState icon={<Wand2 size={22} />} title="Aún no pediste nada al asistente" description="Pídele un itinerario, un borrador de cotización o una respuesta para el cliente." />
          ) : (
            <ul className="grid gap-3">
              {usage.recent.map((request, index) => (
                <RequestCard key={request.id} request={request} index={index} />
              ))}
            </ul>
          )}
        </Card>
        <Card>
          <TintCardTitle icon={Gauge} title="Consumo" />
          <div className="mx-auto grid h-40 w-40 place-items-center rounded-full" style={{ background: `conic-gradient(var(${usage.warning ? "--bad" : "--violet"}) ${Math.max(pct, usage.used > 0 ? 1 : 0) * 3.6}deg, var(--surface-2) 0deg)` }}>
            <div className="grid h-32 w-32 place-items-center rounded-full bg-surface text-center">
              <div>
                <p className="text-[26px] font-bold tracking-tight">{usagePct(usage.used, pct)}</p>
                <p className="text-[11.5px] text-fg-3">{usage.limit === null ? "sin cupo" : `de ${formatNumber(usage.limit)}`}</p>
              </div>
            </div>
          </div>
          <dl className="mt-4 grid gap-2 text-[13px]">
            <div className="flex justify-between"><dt className="text-fg-3">Pedidos disponibles</dt><dd className="font-semibold">{usage.remaining === null ? "Sin límite" : formatNumber(usage.remaining)}</dd></div>
            <div className="flex justify-between"><dt className="text-fg-3">Tokens usados en el mes</dt><dd className="font-semibold">{formatNumber(usage.tokens_in + usage.tokens_out)}</dd></div>
            <div className="flex justify-between"><dt className="text-fg-3">Costo estimado</dt><dd className="font-semibold">USD {usage.cost_usd}</dd></div>
          </dl>
          <p className="mt-4 text-[12px] text-fg-3">Los datos del cliente se reducen a nombre, fechas, pasajeros y preferencias. Tarjetas, documentos y contraseñas se eliminan antes de enviar el pedido.</p>
        </Card>
      </div>
    </>
  );
}
