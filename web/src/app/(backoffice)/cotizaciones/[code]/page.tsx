import { ConsultModeNotice } from "@/components/ui/ConsultMode";
import { BadgeCheck, BriefcaseBusiness, CalendarDays, ClipboardList, FileText, History, Layers, Percent, Plane, Route, Send, Target, TrendingUp, UserRound, Users, Wallet } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { ScopeDenied } from "@/components/shell/ScopeDenied";
import { PageHeader } from "@/components/shell/PageHeader";
import { Avatar } from "@/components/ui/Avatar";
import { StatusBadge } from "@/components/ui/Badge";
import { DownloadButton } from "@/components/ui/DownloadButton";
import { SectionLayout, SectionNav } from "@/components/ui/SectionNav";
import { RecordBand, RecordChip, RecordPanel, Journey, TintTile, ToneScope, RecordBadge } from "@/components/ui/Tinted";
import { AssistantSideAction } from "@/features/growth/AssistantSideAction";
import { QuoteLifecycleActions } from "@/features/quotes/QuoteActions";
import { QuoteConvertAction } from "@/features/quotes/QuoteConvertAction";
import { QuoteDuplicateAction, QuoteReassignAction } from "@/features/quotes/QuoteCopyActions";
import { QuoteExternalOffers } from "@/features/quotes/QuoteExternalOffers";
import { QuoteFollowUpCard } from "@/features/quotes/QuoteFollowUp";
import { ActivitySection, DetailSection, PricingSection, TrackingSection, VersionsSection } from "@/features/quotes/QuoteSections";
import { QuoteWizardAction } from "@/features/quotes/wizard/QuoteWizard";
import { formatDate, formatDateTime, formatMargin, formatMoney, shortName } from "@/lib/format";
import { paxLabel, QUOTE_JOURNEY } from "@/lib/quotes";
import { resolveSections } from "@/lib/sections";
import { isOutOfPortfolio } from "@/lib/server/detail";
import { getAdvisors } from "@/lib/server/leads";
import { getQuoteFollowUp } from "@/lib/server/quote-follow-up";
import { getQuote, getQuoteActivity, getQuoteConversion, getQuoteExternalOffers, getQuoteFormOptions } from "@/lib/server/quotes";
import { statusLabel, statusTone } from "@/lib/tone";

export async function generateMetadata({ params }: PageProps<"/cotizaciones/[code]">): Promise<Metadata> {
  const { code } = await params;
  const quote = await getQuote(code);
  return { title: isOutOfPortfolio(quote) ? "Fuera de tu cartera" : quote.title };
}

const ACTION_LABEL: Record<string, string> = { registrar_vista: "Vista registrada", crear: "Creada", editar: "Editada", enviar: "Enviada", aprobar: "Aprobada", rechazar: "Rechazada", nueva_version: "Nueva versión", convertir: "Convertida en reserva", negociacion: "Negociación", solicitar_aprobacion: "Aprobación interna pedida", aprobar_interna: "Aprobada por Gerencia", rechazar_interna: "Gerencia no la aprobó", duplicar: "Duplicada", reasignar: "Reasignada", vencer: "Venció", anular_aprobacion_interna: "Aprobación interna anulada", seguimiento_programado: "Seguimiento programado", seguimiento_paso: "Paso de seguimiento", seguimiento_pausado: "Seguimiento pausado", seguimiento_reanudado: "Seguimiento reanudado", seguimiento_detenido: "Seguimiento detenido" };

export default async function CotizacionPage({ params, searchParams }: PageProps<"/cotizaciones/[code]">) {
  const [{ code }, { editar, seccion }] = await Promise.all([params, searchParams]);
  const quote = await getQuote(code);
  if (isOutOfPortfolio(quote)) return <ScopeDenied message={quote.outOfPortfolio} back={{ href: "/cotizaciones", label: "Ver mis cotizaciones" }} />;
  const editOptions = quote.status === "borrador" && quote.can.edit ? await getQuoteFormOptions() : null;
  const advisors = quote.can.reassign ? await getAdvisors() : [];
  const conversion = quote.status === "aprobada" && quote.can.register_approval ? await getQuoteConversion(code) : null;
  const reached = Math.max(QUOTE_JOURNEY.findIndex((step) => step.status === quote.status), quote.status === "convertida" ? QUOTE_JOURNEY.length - 1 : -1);
  const closed = ["rechazada", "vencida", "cancelada"].includes(quote.status);
  const visited = new Set([quote.status, ...quote.history.flatMap((event) => [event.before_value, event.after_value]).filter((value): value is string => Boolean(value)), ...(quote.viewed_at ? ["vista"] : [])]);
  const optional = (status: string) => status === "vista" || status === "negociacion";
  const steps = QUOTE_JOURNEY.map((step, index) => ({ label: step.label, status: step.status, at: null, done: !closed && index <= reached && (!optional(step.status) || visited.has(step.status)), skipped: !closed && index < reached && optional(step.status) && !visited.has(step.status) }));
  const base = `/cotizaciones/${encodeURIComponent(quote.code)}`;
  const { active, groups } = resolveSections(
    base,
    [
      { group: "Cotización", id: "detalle", label: "Detalle e ítems", icon: <ClipboardList size={15} />, count: quote.versions[0]?.items.length },
      { group: "Cotización", id: "versiones", label: "Versiones", icon: <Layers size={15} />, count: quote.versions.length },
      { group: "Cotización", id: "pricing", label: "Precio y margen", icon: <TrendingUp size={15} />, show: quote.see_margin },
      { group: "Cotización", id: "aereo-hotel", label: "Aéreo y hotel", icon: <Plane size={15} />, show: quote.can.external_offers === true },
      { group: "Seguimiento", id: "seguimiento", label: "Envío y seguimiento", icon: <Send size={15} />, count: quote.timeline.length },
      { group: "Control", id: "actividad", label: "Actividad", icon: <History size={15} /> },
    ],
    editar ? undefined : seccion,
  );
  const body = await (async () => {
    switch (active) {
      case "versiones":
        return <VersionsSection quote={quote} />;
      case "pricing":
        return <PricingSection quote={quote} />;
      case "aereo-hotel": {
        const offers = await getQuoteExternalOffers(code);
        return <QuoteExternalOffers initial={offers.data} blocked={offers.blocked} versionTotal={String(quote.total)} />;
      }
      case "seguimiento": {
        const followUp = await getQuoteFollowUp(code);
        return <TrackingSection quote={quote} followUp={followUp ? <QuoteFollowUpCard data={followUp} /> : undefined} />;
      }
      case "actividad":
        return <ActivitySection events={await getQuoteActivity(code)} labels={ACTION_LABEL} />;
      default:
        return <DetailSection quote={quote} />;
    }
  })();

  return (
    <ToneScope tone={statusTone(quote.status)}>
      <PageHeader
        back={{ href: "/cotizaciones", label: "Cotizaciones" }}
        jump={false}
        leading={
          <RecordBadge>
            <FileText size={24} />
          </RecordBadge>
        }
        title={quote.title}
        info={
          <span className="ml-2 flex-none">
            <StatusBadge status={quote.status} primary />
          </span>
        }
        subtitle={`${quote.code} · versión ${quote.version}`}
        actions={
          <div className="flex flex-wrap items-center justify-end gap-2">
            {editOptions && <QuoteWizardAction options={editOptions} quote={quote} defaultOpen={editar === "1"} />}
            <DownloadButton href={`/cotizaciones/${quote.code}/pdf/${quote.version}`} label="Propuesta PDF" iconOnlyOnMobile />
            <AssistantSideAction type="quote" code={quote.code} returnPath={base} />
            <QuoteLifecycleActions
              quote={quote}
              more={
                <>
                  {quote.can.duplicate && <QuoteDuplicateAction quote={quote} />}
                  {quote.can.reassign && quote.status !== "convertida" && <QuoteReassignAction quote={quote} advisors={advisors} />}
                </>
              }
            />
            {conversion && <QuoteConvertAction conversion={conversion} lockVersion={quote.lock_version} canVersion={quote.can.edit} hasOpportunity={quote.opportunity !== null} />}
          </div>
        }
      />
      <ConsultModeNotice permissions={["quotes.create", "quotes.send"]} what="editar, enviar ni aprobar cotizaciones" />

      <RecordBand>
        <div className="grid gap-6 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
          <div>
            <p className="text-[13px] font-medium text-fg-2">Total de la versión vigente</p>
            <p className="mt-1 text-[28px] font-bold leading-none tracking-[-0.03em]">{formatMoney(quote.total, quote.currency)}</p>
            {quote.currency !== "PEN" && <p className="mt-2 text-[13.5px] text-fg-2">{formatMoney(quote.total_pen)} al cambio de la cotización</p>}
            <div className="mt-4 flex flex-wrap gap-2">
              <RecordChip icon={<CalendarDays size={14} />}>
                {formatDate(quote.travel_from).replace(/ \d{4}$/, "")} al {formatDate(quote.travel_to)}
              </RecordChip>
              <RecordChip icon={<Users size={14} />}>{paxLabel(quote.pax)}</RecordChip>
            </div>
          </div>
          <RecordPanel solid>
            <p className="mb-3 text-[13.5px] font-semibold">{closed ? (quote.status === "rechazada" ? "El cliente la rechazó" : quote.status === "cancelada" ? "Se canceló" : "Venció sin respuesta") : "Avance de la cotización"}</p>
            {closed ? (
              <p className="text-[13.5px] text-fg-2">{quote.status === "vencida" ? `La vigencia terminó el ${formatDate(quote.valid_until)}.` : (quote.rejected_reason ?? "Ya no sigue el flujo de venta.")}</p>
            ) : (
              <Journey steps={steps} formatAt={(iso) => formatDate(iso)} />
            )}
          </RecordPanel>
        </div>
      </RecordBand>

      <section className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <TintTile icon={UserRound} label="Cliente" value={<Link href={`/crm/clientes/${quote.client.code}`} className="text-[16px] hover:underline">{quote.client.name}</Link>} note={quote.client.code} info={<p>Cliente para quien se armó la cotización. Si nace de una oportunidad, debe ser el mismo cliente de esa oportunidad.</p>} />
        <TintTile icon={Target} label="Oportunidad" value={quote.opportunity ? <Link href={`/crm/oportunidades/${quote.opportunity.code}`} title={quote.opportunity.title} className="group block min-w-0"><span className="block text-[16px] group-hover:underline">{quote.opportunity.code}</span><span className="block truncate text-[12.5px] font-normal text-fg-3">{quote.opportunity.title}</span></Link> : <span className="text-[14px] text-fg-3">Sin oportunidad</span>} note={quote.opportunity?.stage ? statusLabel(quote.opportunity.stage) : undefined} info={<p>Oportunidad comercial de la que nace la cotización. Solo se liga a una oportunidad abierta, que no esté ganada ni perdida.</p>} />
        <TintTile
          icon={quote.reservation ? Route : CalendarDays}
          label={quote.reservation ? "Reserva" : "Vigencia"}
          value={quote.reservation ? <Link href={`/reservas/${quote.reservation.code}`} data-testid="quote-reservation-link" className="text-[16px] hover:underline">{quote.reservation.code}</Link> : <span className="text-[16px]">{quote.days_left === null ? formatDate(quote.valid_until) : quote.days_left < 0 ? "Vencida" : quote.days_left === 0 ? "Vence hoy" : quote.days_left === 1 ? "1 día" : `${quote.days_left} días`}</span>}
          note={quote.reservation ? "Generada desde esta cotización" : quote.days_left === null ? "Fecha de validez" : `Hasta el ${formatDate(quote.valid_until)}`}
          info={quote.reservation ? <p>Reserva creada al convertir esta cotización.</p> : <p>Días que quedan hasta la fecha de validez de la cotización. Si ya no está abierta, se muestra esa fecha.</p>}
        />
        {quote.margin_pct === null ? (
          <TintTile icon={Percent} label="Descuento" value={`${Number(quote.versions[0]?.discount_pct ?? 0)} %`} note={`Versión ${quote.version}`} info={<p>Descuento aplicado en la última versión de la cotización.</p>} />
        ) : (
          <TintTile icon={Wallet} label="Margen" value={formatMargin(quote.margin_pct)} note={`Descuento ${Number(quote.versions[0]?.discount_pct ?? 0)} %`} info={<p>Margen de la versión vigente: venta neta sin impuestos menos el costo de los servicios, dividido entre la venta neta.</p>} />
        )}
        <TintTile icon={BriefcaseBusiness} label="Vendedor" value={<span className="flex items-center gap-2 text-[16px]"><Avatar name={quote.owner.name} size="xs" solid />{shortName(quote.owner.name)}</span>} note="Responsable" info={<p>Asesor dueño de la cotización: quien la creó o a quien se la reasignaron después.</p>} />
      </section>

      {quote.status === "vencida" && (
        <p className="mb-5 rounded-card border border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_10%,transparent)] px-4 py-3 text-[13.5px]">
          <b className="font-semibold">Venció el {formatDate(quote.valid_until)}.</b> Ya no puede aprobarse ni enviarse; crea una nueva versión para renovar la vigencia.
        </p>
      )}
      {quote.approval && ["aprobada", "convertida"].includes(quote.status) && (
        <p data-testid="quote-approved-notice" className="mb-5 flex flex-wrap items-center gap-x-2 rounded-card border border-[color-mix(in_srgb,var(--ok)_35%,transparent)] bg-[color-mix(in_srgb,var(--ok)_9%,transparent)] px-4 py-3 text-[13.5px]">
          <BadgeCheck size={16} className="flex-none text-ok" />
          <b className="font-semibold">Aprobada por el cliente{quote.approval.version ? ` en la versión ${quote.approval.version}` : ""}.</b>
          <span className="text-fg-2">
            {[quote.approval.by, formatDateTime(quote.approval.at), quote.approval.channel, quote.approval.reference ? `ref. ${quote.approval.reference}` : null].filter(Boolean).join(" · ")}
          </span>
        </p>
      )}
      {quote.internal?.required && quote.internal.status === "pendiente" && (
        <p data-testid="quote-internal-approval-banner" data-state="pendiente" className="mb-5 rounded-card border border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_10%,transparent)] px-4 py-3 text-[13.5px]">
          <b className="font-semibold">Esperando a Gerencia.</b> No se puede enviar al cliente hasta que se decida la aprobación interna.{" "}
          {active !== "seguimiento" && (
            <Link href={`${base}?seccion=seguimiento`} scroll={false} className="font-semibold text-[var(--tint)] hover:underline">
              Ver la solicitud
            </Link>
          )}
        </p>
      )}

      <SectionLayout nav={<SectionNav label="Secciones de la cotización" groups={groups} active={active} testId="quote-sections" />}>{body}</SectionLayout>
    </ToneScope>
  );
}
