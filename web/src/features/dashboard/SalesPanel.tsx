import { CalendarCheck, FilePlus2, FileText, Funnel, HeartHandshake, Luggage, PhoneCall, UserPlus, Users, Zap, type LucideIcon } from "lucide-react";
import Link from "next/link";
import { StatusBadge } from "@/components/ui/Badge";
import type { Figure } from "./AttentionList";
import type { HomeBlock } from "./HomeBoard";
import type { ActivityRow, SalesData } from "@/lib/dashboard";
import { toneStyle, type Tone } from "@/lib/tone";
import { activityTypeLabel } from "@/lib/activities";
import { formatDateTime, formatMoney, formatPercent } from "@/lib/format";
import { HBars, MaybeLink, PanelCard, PanelLink, RowList, SubHeading, shortDate, type CanOpen } from "./DashboardBlocks";
import { byCurrency, money, plural } from "./panelFormat";
import { CompleteActivityAction, TakeLeadButton } from "./PanelActions";
import { leadStatusLabel } from "@/lib/leads";

const STAGE_TONES = ["info", "t1", "violet", "sun"] as const;

const QUICK: { href: string; label: string; note: string; icon: LucideIcon; tone: Tone }[] = [
  { href: "/crm/leads/nuevo", label: "Nueva consulta", note: "Registra a un interesado", icon: UserPlus, tone: "info" },
  { href: "/cotizaciones/nueva", label: "Nueva cotización", note: "Arma una propuesta", icon: FilePlus2, tone: "accent" },
  { href: "/crm/clientes", label: "Mis clientes", note: "Tu cartera y su 360", icon: Users, tone: "t1" },
  { href: "/crm/postventa", label: "Postventa", note: "Encuestas y casos", icon: HeartHandshake, tone: "ok" },
];

function daysLeft(today: string, date: string | null): number | null {
  if (!date) return null;
  return Math.round((new Date(`${date}T12:00:00`).getTime() - new Date(`${today}T12:00:00`).getTime()) / 86400000);
}

function activityItem(activity: ActivityRow, complete = false) {
  return {
    key: activity.code,
    icon: PhoneCall,
    tone: activity.status === "vencida" ? ("bad" as const) : ("t4" as const),
    title: activity.subject,
    detail: [activityTypeLabel(activity.type), activity.due_at ? formatDateTime(activity.due_at, false) : null].filter(Boolean).join(" · "),
    aside: complete ? <CompleteActivityAction code={activity.code} subject={activity.subject} /> : <StatusBadge status={activity.status} />,
  };
}

export function salesFigures({ kpis, month }: SalesData): Figure[] {
  return [
    { label: "Mis ventas en curso", value: money(kpis.pipeline.amount), note: `${plural(kpis.pipeline.count, "oportunidad", "oportunidades")}, probable ${money(kpis.pipeline.weighted)}`, href: "/crm/oportunidades", info: <p>Tus oportunidades abiertas, en soles. El monto probable multiplica cada una por su probabilidad.</p> },
    { label: "Cotizaciones abiertas", value: kpis.quotes.open, note: kpis.quotes.expiring > 0 ? `${kpis.quotes.expiring} vencen en 7 días o menos` : "Ninguna vence esta semana", href: "/cotizaciones", info: <p>Tus cotizaciones en borrador, enviadas, vistas o en negociación. Debajo, las enviadas cuya validez termina en los próximos 7 días.</p> },
    { label: "Mi conversión", value: kpis.conversion.opportunities === null ? "Sin cierres aún" : formatPercent(kpis.conversion.opportunities, 0), note: `${kpis.conversion.won} de ${plural(kpis.conversion.closed, "cerrada", "cerradas")}`, info: <p>Tus oportunidades ganadas entre las cerradas (ganadas y perdidas). De tus consultas sin duplicados se convirtieron {kpis.conversion.leads_converted} de {kpis.conversion.leads_total}.</p> },
    { label: `Comisión de ${month}`, value: formatMoney(kpis.commission.amount), note: kpis.commission.by_currency.length > 1 ? byCurrency(kpis.commission.by_currency) : "Estimada, sin anuladas", info: <p>Tus comisiones no anuladas de reservas cuyo viaje empieza este mes, en soles.</p> },
  ];
}

export function salesBlocks(data: SalesData, can: CanOpen): HomeBlock[] {
  const shortcuts = QUICK.filter((item) => can(item.href));
  return [
{ id: "leads", title: "Mis consultas", about: "Personas interesadas a tu cargo y las que puedes tomar.", node: (
<PanelCard icon={UserPlus} title="Mis consultas" aside={<PanelLink href="/crm/leads" can={can}>Consultas</PanelLink>}>
          <RowList
            empty="No tienes consultas activas."
            items={data.leads.map((lead) => ({
              key: lead.code,
              icon: UserPlus,
              tone: lead.status === "nuevo" ? "info" : "mute",
              title: (
                <MaybeLink href={`/crm/leads/${lead.code}`} can={can}>
                  {lead.name}
                </MaybeLink>
              ),
              detail: [lead.destination, lead.pax ? plural(lead.pax, "pasajero", "pasajeros") : null, lead.score !== null ? `puntaje ${lead.score}` : null].filter(Boolean).join(" · "),
              aside: <StatusBadge status={lead.status} label={leadStatusLabel(lead.status)} />,
            }))}
          />
          <SubHeading>Sin asignar, disponibles para tomar</SubHeading>
          <RowList
            empty="No hay consultas en la bolsa común."
            items={data.pool.map((lead) => ({
              key: lead.code,
              title: (
                <MaybeLink href={`/crm/leads/${lead.code}`} can={can}>
                  {lead.name}
                </MaybeLink>
              ),
              detail: [lead.source, lead.destination, lead.pax ? plural(lead.pax, "pasajero", "pasajeros") : null].filter(Boolean).join(" · "),
              aside: data.can.take ? <TakeLeadButton code={lead.code} /> : undefined,
            }))}
          />
        </PanelCard>
) },
{ id: "activities", title: "Mi agenda", about: "Lo que toca hoy y lo próximo.", node: (
<PanelCard icon={CalendarCheck} title="Mi agenda" aside={<PanelLink href="/crm/actividades" can={can}>Agenda</PanelLink>}>
          <SubHeading>Hoy y vencidas</SubHeading>
          <RowList empty="Nada pendiente para hoy." items={data.activities.due.map((activity) => activityItem(activity, data.can.complete))} />
          {data.activities.next.length > 0 && (
            <>
              <SubHeading>Próximas</SubHeading>
              <RowList empty="" items={data.activities.next.map((activity) => activityItem(activity))} />
            </>
          )}
        </PanelCard>
) },
{ id: "expiring", title: "Cotizaciones por vencer", about: "Propuestas que conviene seguir esta semana.", node: (
<PanelCard icon={FileText} title="Mis cotizaciones por vencer" aside={<PanelLink href="/cotizaciones" can={can}>Cotizaciones</PanelLink>}>
          <RowList
            empty="Ninguna cotización vence en los próximos 7 días."
            items={data.expiring.map((quote) => {
              const left = daysLeft(data.today, quote.valid_until);
              return {
                key: quote.code,
                title: (
                  <MaybeLink href={`/cotizaciones/${quote.code}`} can={can}>
                    {quote.title}
                  </MaybeLink>
                ),
                detail: `${quote.client} · ${left === null ? "sin validez" : left < 0 ? "vencida" : left === 0 ? "vence hoy" : `vence en ${left} d`} · ${quote.viewed ? "vista" : "no abierta"}`,
                aside: (
                  <>
                    <b className="font-mono">{formatMoney(quote.total, quote.currency)}</b>
                    {quote.margin !== null && <span className={quote.margin < 15 ? "text-bad" : "text-fg-3"}>margen {formatPercent(quote.margin)}</span>}
                  </>
                ),
              };
            })}
          />
        </PanelCard>
) },
{ id: "trips", title: "Mis próximos viajes", about: "Tus clientes que están por viajar.", node: (
<PanelCard icon={Luggage} title="Mis próximos viajes" aside={<PanelLink href="/reservas" can={can}>Reservas</PanelLink>}>
          <RowList
            empty="No tienes viajes próximos."
            items={data.trips.map((trip) => ({
              key: trip.code,
              icon: Luggage,
              tone: "t3",
              title: (
                <MaybeLink href={`/reservas/${trip.code}`} can={can}>
                  {trip.title}
                </MaybeLink>
              ),
              detail: `${shortDate(trip.date)} · ${plural(trip.passengers, "pasajero", "pasajeros")}`,
              aside: <StatusBadge status={trip.status} />,
            }))}
          />
        </PanelCard>
) },
{ id: "pipeline", title: "Mis ventas en curso", about: "Monto por etapa y cierres cercanos.", wide: true, node: (
<PanelCard icon={Funnel} title="Mis ventas en curso" aside={<PanelLink href="/crm/oportunidades" can={can}>Tablero</PanelLink>}>
          <HBars empty="No tienes oportunidades abiertas." rows={data.stages.map((stage, index) => ({ key: stage.code, label: `${stage.name} (${stage.count})`, value: stage.amount, display: formatMoney(stage.amount), tone: STAGE_TONES[index % 4] }))} />
          {data.closing.length > 0 && (
            <>
              <SubHeading>Cierre más próximo</SubHeading>
              <RowList
                empty=""
                items={data.closing.map((row) => ({
                  key: row.code,
                  title: (
                    <MaybeLink href={`/crm/oportunidades/${row.code}`} can={can}>
                      {row.title}
                    </MaybeLink>
                  ),
                  detail: row.close ? `Cierre ${shortDate(row.close)}` : "Sin fecha de cierre",
                  aside: <StatusBadge status={row.stage} />,
                }))}
              />
            </>
          )}
        </PanelCard>
) },
{ id: "shortcuts", title: "Accesos rápidos", about: "Botones para crear y consultar.", wide: true, extra: true, node: (
<PanelCard icon={Zap} title="Accesos rápidos">
            <ul className="grid grid-cols-2 gap-2.5 md:grid-cols-4">
              {shortcuts.map((item) => (
                <li key={item.href}>
                  <Link href={item.href} style={toneStyle(item.tone)} className="lift flex items-center gap-3 rounded-tile border border-line px-3.5 py-3 transition-colors hover:border-[color-mix(in_srgb,var(--tint)_40%,transparent)]">
                    <span className="grid h-9 w-9 flex-none place-items-center rounded-[11px] bg-[color-mix(in_srgb,var(--tint)_14%,transparent)] text-[var(--tint)]">
                      <item.icon size={17} />
                    </span>
                    <span className="min-w-0">
                      <b className="block truncate text-[13.5px] font-semibold">{item.label}</b>
                      <span className="block truncate text-[12px] text-fg-3">{item.note}</span>
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          </PanelCard>
) },
  ];
}
