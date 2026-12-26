import { ConsultModeNotice } from "@/components/ui/ConsultMode";
import { ArrowRight, CalendarDays, Check, CircleSlash, Compass, Gauge, Mail, MapPin, Merge, MessageSquareText, Package, Phone, Route, Tags, Target, Timer, Users } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { ScopeDenied } from "@/components/shell/ScopeDenied";
import { PageHeader } from "@/components/shell/PageHeader";
import { StatusBadge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { RecordBand, RecordChip, RecordPanel, Journey, SOFT_TINT, TintCardTitle, TintTile, ToneScope, RecordBadge } from "@/components/ui/Tinted";
import { cn } from "@/lib/cn";
import { formatDate, formatDateTime, formatMoney, initials, shortName } from "@/lib/format";
import { leadStatusLabel, formatMinutes, INTENT_LEVEL, missingText, type LeadDetail } from "@/lib/leads";
import { ActivityCreateAction } from "@/features/activities/ActivityForms";
import { RelatedActivities } from "@/features/activities/ActivityRow";
import { RecordHistory } from "@/features/crm/RecordHistory";
import { AssistantSideAction } from "@/features/growth/AssistantSideAction";
import { LeadActions } from "@/features/leads/LeadActions";
import { LeadDuplicates } from "@/features/leads/LeadDuplicates";
import { LeadInlineFields } from "@/features/leads/LeadInlineFields";
import { LeadIntentCard } from "@/features/leads/LeadIntentCard";
import { LeadQuickLog } from "@/features/leads/LeadQuickLog";
import { clockStageLabel, clockSummary } from "@/features/leads/ResponseClock";
import { AttributionCard } from "@/features/marketing/AttributionCard";
import { getRelatedOptions } from "@/lib/server/activities";
import { isOutOfPortfolio } from "@/lib/server/detail";
import { getAdvisors, getCatalogs, getLead } from "@/lib/server/leads";
import { getOpportunityFormOptions } from "@/lib/server/opportunities";
import { currentUser } from "@/lib/server/me";
import { statusLabel, statusTone } from "@/lib/tone";

export async function generateMetadata({ params }: PageProps<"/crm/leads/[code]">): Promise<Metadata> {
  const { code } = await params;
  const lead = await getLead(code);
  return { title: isOutOfPortfolio(lead) ? "Fuera de tu cartera" : lead.name };
}

function firstResponse(lead: LeadDetail) {
  if (lead.first_contact_at) {
    const from = new Date(lead.assigned_at ?? lead.created_at).getTime();
    const minutes = Math.max(0, (new Date(lead.first_contact_at).getTime() - from) / 60000);
    return { value: formatMinutes(minutes), note: `Contactada el ${formatDateTime(lead.first_contact_at, false)}`, late: false };
  }
  if (lead.response_clock) return { value: clockStageLabel(lead.response_clock), note: clockSummary(lead.response_clock), late: lead.response_clock.late };
  return { value: "—", note: "Sin reloj: la consulta está cerrada", late: false };
}

function journey(lead: LeadDetail) {
  const order = ["nuevo", "contactado", "calificado", "convertido"];
  const reached = order.indexOf(lead.status);
  return [
    { label: "Nueva", at: lead.validated_at ?? lead.created_at, done: true },
    { label: "Contactada", at: lead.first_contact_at, done: reached >= 1 },
    { label: "Calificada", at: lead.bant?.qualified_at ?? null, done: reached >= 2 },
    { label: "Convertida", at: lead.converted?.at ?? null, done: reached >= 3 },
  ];
}

export default async function LeadPage({ params, searchParams }: PageProps<"/crm/leads/[code]">) {
  const { code } = await params;
  const { editar } = await searchParams;
  const [found, catalogs, me, advisors, opportunityOptions, activityOptions] = await Promise.all([getLead(code), getCatalogs(), currentUser(), getAdvisors(), getOpportunityFormOptions(), getRelatedOptions()]);
  if (isOutOfPortfolio(found)) return <ScopeDenied message={found.outOfPortfolio} back={{ href: "/crm/leads", label: "Ver mis consultas" }} />;
  const lead = found;
  const mine = lead.owner_id === null || lead.owner_id === me.id || me.permissions.includes("crm.records.reassign");
  const closed = lead.status === "descartado" || lead.status === "duplicado";
  const steps = journey(lead);
  const response = firstResponse(lead);

  return (
    <ToneScope tone={closed ? "mute" : statusTone(lead.status)}>
      <PageHeader
        back={{ href: "/crm/leads", label: "Consultas" }}
        jump={false}
        leading={<RecordBadge>{initials(lead.name)}</RecordBadge>}
        title={lead.name}
        info={
          <span className="ml-2 flex-none">
            <StatusBadge status={lead.status} label={leadStatusLabel(lead.status)} primary />
          </span>
        }
        subtitle={[lead.code, lead.company].filter(Boolean).join(" · ")}
        actions={
          <div className="flex flex-wrap items-center justify-end gap-2">
            {!closed && <AssistantSideAction type="lead" code={lead.code} returnPath={`/crm/leads/${encodeURIComponent(lead.code)}`} />}
            {catalogs && <LeadActions lead={lead} catalogs={catalogs} viewerId={me.id} advisors={advisors} opportunityOptions={opportunityOptions} editOpen={editar === "1"} />}
          </div>
        }
      />
      <ConsultModeNotice permissions={["crm.leads.manage"]} what="gestionar consultas" />

      <RecordBand>
        <div className="grid gap-6 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]">
          <div>
            <p className="text-[13px] font-medium text-fg-2">Interés</p>
            <p className="mt-1 text-[28px] font-bold leading-tight tracking-[-0.03em]">
              {lead.interest}
              {lead.destination ? ` · ${lead.destination}` : ""}
            </p>
            <div className="mt-4 flex flex-wrap gap-2">
              {lead.travel_date && <RecordChip icon={<CalendarDays size={14} />}>Viaja el {formatDate(lead.travel_date)}</RecordChip>}
              {lead.pax > 0 && <RecordChip icon={<Users size={14} />}>{lead.pax} {lead.pax === 1 ? "pasajero" : "pasajeros"}</RecordChip>}
              {lead.product && (
                <Link href={`/catalogo/productos/${encodeURIComponent(lead.product.code)}`} className="transition hover:brightness-110">
                  <RecordChip icon={<Package size={14} />}>{lead.product.name}</RecordChip>
                </Link>
              )}
              <RecordChip icon={<Route size={14} />}>
                {lead.source} · {lead.channel}
              </RecordChip>
            </div>
          </div>
          <RecordPanel solid>
            <p className="mb-3.5 text-[13.5px] font-semibold text-fg">{closed ? leadStatusLabel(lead.status) : "Recorrido de la consulta"}</p>
            {closed ? (
              <p className="flex items-start gap-2 text-[13.5px] text-fg-2">
                <CircleSlash size={16} className="mt-0.5 flex-none" />
                {lead.status === "duplicado" && lead.duplicate_of ? (
                  <span>
                    {lead.duplicate_of.type === "client" ? "Ya existe como cliente: " : "Duplicado de la consulta "}
                    <Link href={lead.duplicate_of.type === "client" ? `/crm/clientes/${lead.duplicate_of.code}` : `/crm/leads/${lead.duplicate_of.code}`} className="font-semibold text-fg hover:underline">
                      {lead.duplicate_of.name} ({lead.duplicate_of.code})
                    </Link>
                    .
                  </span>
                ) : (
                  <span>
                    {["Se descartó", lead.discarded_from ? `estando en ${leadStatusLabel(lead.discarded_from)}` : null, lead.discarded_at ? `el ${formatDate(lead.discarded_at)}` : null].filter(Boolean).join(" ")}
                    {lead.discard_reason ? (
                      <>
                        {": "}
                        <b className="font-semibold text-fg">{lead.discard_reason}</b>
                      </>
                    ) : null}
                    .{lead.discard_detail ? ` ${lead.discard_detail}` : ""}
                  </span>
                )}
              </p>
            ) : (
              <Journey steps={steps} formatAt={(iso) => formatDateTime(iso, false)} />
            )}
          </RecordPanel>
        </div>
      </RecordBand>

      <LeadDuplicates lead={lead} canAct={mine} />

      {!closed && lead.status !== "convertido" && <LeadInlineFields key={lead.lock_version} lead={lead} advisors={advisors} editable={mine} />}

      {!closed && lead.unclassified.length > 0 && (
        <p className="mb-5 flex flex-wrap items-center gap-2 rounded-xl bg-surface-2 px-4 py-3 text-[13px] text-fg-2" data-testid="lead-unclassified">
          <Tags size={15} className="text-fg-3" />
          Falta clasificar {missingText(lead.unclassified)}. Los pide la calificación; puedes completarlos ahí o con Editar.
        </p>
      )}

      <section className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-3">
        <TintTile
          icon={Compass}
          label="Intención de compra"
          value={`${lead.intent.score} / 100`}
          note={INTENT_LEVEL[lead.intent.level].label}
          info={<p>Qué tan cerca está de comprar: cuándo viaja, cuántos son, si ya es cliente, el ticket típico del destino y la fuente. Ordena la cola comercial; el detalle está en «Por qué tiene esta intención».</p>}
        />
        {lead.bant ? (
          <TintTile icon={Target} label="Puntaje de calificación" value={`${lead.score} / 100`} note={lead.score >= 50 ? "Alcanza para calificar" : "No alcanza para calificar"} info={<p>Suma de las cuatro respuestas de la última calificación. Desde 50 la consulta puede pasar a calificada. Una fusión conserva el puntaje más alto.</p>} />
        ) : (
          <TintTile
            icon={Target}
            label="Calidad del dato"
            value={`${lead.quality} / 70`}
            note={lead.quality >= 55 ? "Registro completo" : lead.quality >= 40 ? "Faltan algunos datos" : "Difícil de trabajar"}
            info={<p>Qué tan completo está el registro: correo, teléfono, fecha, pasajeros y empresa. No dice si comprará: eso lo mide la intención. Antes de la calificación es también el puntaje con el que se puede marcar como calificada (50 o más).</p>}
          />
        )}
        <TintTile
          icon={Timer}
          label="Primera respuesta"
          value={<span className={cn("text-[16px]", response.late && "text-bad")}>{response.value}</span>}
          note={response.note}
          info={<p>Minutos desde que se asignó hasta el primer contacto con el cliente: una llamada, mensaje, correo o reunión registrados. Si nadie la ha tomado, cuenta el plazo para asignarla. Los plazos se cambian en Consultas › Ajustes.</p>}
        />
      </section>

      <div className="grid gap-5 lg:grid-cols-2">
        {lead.bant && <BantCard bant={lead.bant} />}
        <Card>
          <TintCardTitle icon={Phone} title="Contacto" />
          <FieldList
            fields={[
              { label: "Correo", value: lead.email ? <a href={`mailto:${lead.email}`} className="hover:underline">{lead.email}</a> : "—" },
              { label: "Teléfono", value: lead.phone ?? "—" },
              ...(lead.company ? [{ label: "Empresa", value: lead.company }] : []),
            ]}
          />
          <div className="mt-3 flex flex-wrap gap-2">
            {lead.email && (
              <a href={`mailto:${lead.email}`} className={cn("inline-flex items-center gap-1.5 rounded-[10px] px-3 py-2 text-[13px] font-semibold text-[var(--tint)]", SOFT_TINT)}>
                <Mail size={15} />
                Escribir
              </a>
            )}
          </div>
        </Card>
        <LeadIntentCard intent={lead.intent} />
        <AttributionCard attribution={lead.attribution} note="La oportunidad y la reserva que nazcan de esta consulta lo heredan, y Reportes › Campañas suma su ingreso." />

        <Card>
          {lead.converted ? (
            <>
              <TintCardTitle icon={Check} title="Se convirtió en" />
              <ul className="flex flex-col gap-2">
                <ResultRow href={`/crm/clientes/${lead.converted.client.code}`} label="Cliente" title={lead.converted.client.name} detail={lead.converted.client.code} />
                {lead.converted.opportunity && (
                  <ResultRow
                    href={`/crm/oportunidades/${lead.converted.opportunity.code}`}
                    label="Oportunidad"
                    title={lead.converted.opportunity.title}
                    detail={`${lead.converted.opportunity.code} · ${formatMoney(lead.converted.opportunity.amount, lead.converted.opportunity.currency)}`}
                  />
                )}
              </ul>
            </>
          ) : (
            <>
              <TintCardTitle icon={MessageSquareText} title="Notas" />
              <p className="whitespace-pre-line text-[13.5px] text-fg-2">{lead.notes ?? "Sin notas todavía."}</p>
              {lead.destination && (
                <p className="mt-3 flex items-center gap-2 text-[13px] text-fg-3">
                  <MapPin size={14} />
                  {lead.destination}
                </p>
              )}
            </>
          )}
        </Card>
      </div>

      {lead.absorbed.length > 0 && (
        <p className="mt-5 flex flex-wrap items-center gap-2 rounded-xl bg-surface-2 px-4 py-3 text-[13px] text-fg-2">
          <Merge size={15} className="text-fg-3" />
          Absorbió a
          {lead.absorbed.map((item, index) => (
            <span key={item.code}>
              <Link href={`/crm/leads/${item.code}`} className="font-semibold text-fg hover:underline">
                {item.name} ({item.code})
              </Link>
              {index < lead.absorbed.length - 1 ? "," : ""}
            </span>
          ))}
        </p>
      )}

      <div className="mt-5 grid gap-5 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
        <RelatedActivities
          activities={lead.activities}
          options={activityOptions}
          showRelation={false}
          empty="Sin llamadas, mensajes ni reuniones todavía."
          composer={activityOptions && mine && !closed ? <LeadQuickLog lead={{ code: lead.code, name: lead.name }} options={activityOptions} /> : undefined}
          action={activityOptions && mine ? <ActivityCreateAction options={activityOptions} preset={{ type: "lead", code: lead.code, name: lead.name }} label="Actividad" size="sm" variant="secondary" /> : undefined}
        />
        <RecordHistory events={lead.history} current={lead.code} translate={statusLabel} />
      </div>
    </ToneScope>
  );
}

const BANT_ROWS = [
  { key: "budget", label: "Presupuesto" },
  { key: "authority", label: "Decisión" },
  { key: "need", label: "Necesidad" },
  { key: "timeline", label: "Plazo" },
] as const;

function BantCard({ bant }: { bant: NonNullable<LeadDetail["bant"]> }) {
  return (
    <Card>
      <TintCardTitle icon={Gauge} title="Calificación" aside={<span className="text-[12.5px] text-fg-3">{formatDateTime(bant.qualified_at, false)}{bant.qualified_by ? ` · ${shortName(bant.qualified_by)}` : ""}</span>} />
      <ul className="flex flex-col gap-2.5">
        {BANT_ROWS.map((row) => (
          <li key={row.key} className="group grid grid-cols-[96px_1fr_32px] items-center gap-3 text-[13px]">
            <span className="text-fg-2">{row.label}</span>
            <span className="h-2 overflow-hidden rounded-full bg-surface-2">
              <span className="block h-full origin-left rounded-full bg-[var(--tint)] transition-[filter] group-hover:brightness-110 motion-safe:animate-[fill-x_700ms_cubic-bezier(0.4,0,0.2,1)_backwards]" style={{ width: `${(bant[row.key] / 25) * 100}%` }} />
            </span>
            <b className="text-right font-mono text-[12.5px]">{bant[row.key]}</b>
          </li>
        ))}
      </ul>
      {(bant.declared_amount || bant.notes) && (
        <p className="mt-3 text-[13px] text-fg-2">
          {bant.declared_amount && <b className="text-fg">Piensa invertir {formatMoney(bant.declared_amount, bant.currency ?? "PEN")}. </b>}
          {bant.notes}
        </p>
      )}
    </Card>
  );
}

function ResultRow({ href, label, title, detail }: { href: string; label: string; title: string; detail: string }) {
  return (
    <li>
      <Link href={href} className={cn("flex items-center gap-3 rounded-[12px] px-3.5 py-3 transition hover:brightness-[0.98]", SOFT_TINT)}>
        <span className="min-w-0 flex-1">
          <span className="block text-[11.5px] font-semibold text-[var(--tint)]">{label}</span>
          <b className="block truncate text-[13.5px] font-semibold">{title}</b>
          <span className="block text-xs text-fg-3">{detail}</span>
        </span>
        <ArrowRight size={16} className="flex-none text-[var(--tint)]" />
      </Link>
    </li>
  );
}
