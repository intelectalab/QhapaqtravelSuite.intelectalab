import { BadgeCheck, BarChart3, CalendarClock, ClipboardList, FileText, Filter, Gauge, ListChecks, ShieldAlert, Target, Users } from "lucide-react";
import { StatusBadge } from "@/components/ui/Badge";
import { ProgressBar } from "@/components/ui/MiniTable";
import { SimpleTable } from "@/components/ui/SimpleTable";
import type { Figure } from "./AttentionList";
import { WeekAhead } from "./WeekAhead";
import type { HomeBlock } from "./HomeBoard";
import type { ExecutiveData, ManagerData } from "@/lib/dashboard";
import { activityTypeLabel } from "@/lib/activities";
import { formatDateTime, formatMoney, formatPercent } from "@/lib/format";
import { DepartureList, HBars, IncidentList, MaybeLink, PanelCard, PanelLink, RowList, ServicesTable, StatLine, SubHeading, shortDate, type CanOpen } from "./DashboardBlocks";
import { ApproveQuoteAction } from "./PanelActions";
import { closedMonths, money } from "./panelFormat";
import { TrendBars } from "./TrendBars";

const FUNNEL_TONES = ["info", "t1", "violet", "sun", "ok"] as const;

export function executiveFigures({ kpis }: ExecutiveData): Figure[] {
  const { sales, margin } = kpis;
  return [
    { label: "Ventas del mes", value: money(sales.value), note: sales.previous_label ? `${money(sales.previous)} en todo ${sales.previous_label.toLowerCase()}` : "Primer mes con ventas", href: "/reportes", info: <p>Total de las reservas vendidas (confirmadas, en operación, completadas o con pagos o proveedores pendientes) creadas este mes, en soles al tipo de cambio de cada reserva.</p> },
    { label: "Margen bruto", value: margin.value === null ? "Sin ventas aún" : formatPercent(margin.value), note: margin.previous === null ? "Sin mes anterior para comparar" : `${formatPercent(margin.previous)} el mes anterior`, href: "/finanzas/rentabilidad", info: <p>Ventas del mes menos el costo de sus servicios no cancelados, dividido entre las ventas.</p> },
    { label: "Ventas en curso", value: money(kpis.pipeline.amount), note: `${kpis.pipeline.count} ${kpis.pipeline.count === 1 ? "oportunidad" : "oportunidades"}`, href: "/crm/oportunidades", info: <p>Monto de las oportunidades que no están ganadas ni perdidas, en soles.</p> },
    { label: "Reservas activas", value: kpis.active.reservations, note: `${kpis.active.passengers} ${kpis.active.passengers === 1 ? "pasajero" : "pasajeros"}`, href: "/reservas", info: <p>Reservas confirmadas, en operación o con algo pendiente, sin contar borradores, canceladas ni completadas. Debajo, sus pasajeros registrados.</p> },
    { label: "Por cobrar", value: money(kpis.receivable.open), note: kpis.receivable.overdue_count > 0 ? `${money(kpis.receivable.overdue)} vencido` : "Nada vencido", href: "/finanzas/cobros", info: <p>Saldo de las cuentas por cobrar abiertas, parciales o vencidas, en soles. Debajo, la parte que ya pasó su fecha de vencimiento.</p> },
  ];
}

export function executiveBlocks(data: ExecutiveData, can: CanOpen): HomeBlock[] {
  const months = closedMonths(data.months);
  const first = data.funnel.steps[0]?.count ?? 0;
  return [
{ id: "week", title: "Salidas de los próximos 7 días", about: "Cada día con sus viajes, asientos vendidos y guía.", wide: true, node: <WeekAhead today={data.today} rows={data.departures} can={can} /> },
...(data.manager ? managerBlocks(data.manager, can) : []),
{ id: "services", title: "Servicios de los próximos 7 días", about: "Transporte, entradas y hoteles, con su estado.", wide: true, extra: true, node: (
<PanelCard icon={CalendarClock} title="Servicios de los próximos 7 días" aside={<PanelLink href="/operaciones/calendario" can={can}>Calendario</PanelLink>}>
          <ServicesTable rows={data.services} can={can} empty="No hay servicios programados en los próximos 7 días." />
        </PanelCard>
) },
{ id: "departures", title: "Salidas y cupos", about: "La lista completa, más allá de esta semana.", extra: true, node: (
<DepartureList rows={data.departures} can={can} />
) },
{ id: "quotes", title: "Cotizaciones en seguimiento", about: "Propuestas que esperan respuesta del cliente.", node: (
<PanelCard icon={FileText} title="Cotizaciones en seguimiento" aside={<PanelLink href="/cotizaciones" can={can}>Cotizaciones</PanelLink>}>
          <RowList
            empty="No hay cotizaciones enviadas esperando respuesta."
            items={data.quotes.map((quote) => ({
              key: quote.code,
              title: (
                <MaybeLink href={`/cotizaciones/${quote.code}`} can={can}>
                  {quote.title}
                </MaybeLink>
              ),
              detail: `${quote.client} · v${quote.version}${quote.valid_until ? ` · vence ${shortDate(quote.valid_until)}` : ""}`,
              aside: (
                <>
                  <b className="font-mono">{formatMoney(quote.total, quote.currency)}</b>
                  <StatusBadge status={quote.status} />
                </>
              ),
            }))}
          />
        </PanelCard>
) },
{ id: "sales", title: "Ventas y costo de proveedores", about: "Los últimos meses cerrados, en soles.", node: (
<PanelCard icon={BarChart3} title="Ventas y costo de proveedores" aside={<PanelLink href="/finanzas/rentabilidad" can={can}>Rentabilidad</PanelLink>}>
          <p className="-mt-2 mb-3 text-[12.5px] text-fg-3">Meses cerrados, en soles</p>
          <TrendBars labels={months.map((month) => month.label)} unit="money" series={[{ name: "Ventas", tone: "t1", values: months.map((month) => month.sales) }, { name: "Costo de proveedores", tone: "sun", values: months.map((month) => month.cost) }]} />
        </PanelCard>
) },
{ id: "activities", title: "Pendientes del equipo", about: "Llamadas, tareas y reuniones por hacer.", node: (
<PanelCard icon={ListChecks} title="Pendientes del equipo" aside={<PanelLink href="/crm/actividades" can={can}>Agenda</PanelLink>}>
          <RowList
            empty="El equipo no tiene actividades pendientes."
            items={data.activities.map((activity) => ({
              key: activity.code,
              icon: ClipboardList,
              tone: activity.status === "vencida" ? "bad" : "t4",
              title: activity.subject,
              detail: [activityTypeLabel(activity.type), activity.due_at ? formatDateTime(activity.due_at, false) : null, activity.owner?.split(" ")[0]].filter(Boolean).join(" · "),
              aside: <StatusBadge status={activity.status} />,
            }))}
          />
        </PanelCard>
) },
{ id: "funnel", title: "De la consulta a la reserva", about: "Cuántas consultas del mes terminan en venta.", node: (
<PanelCard icon={Filter} title={`De la consulta a la reserva en ${data.month}`}>
          <HBars
            empty="Aún no entran consultas este mes."
            rows={data.funnel.steps.map((step, index) => ({ key: step.key, label: step.label, value: step.count, tone: FUNNEL_TONES[index], display: index === 0 || first === 0 ? String(step.count) : `${step.count} · ${Math.round((step.count / first) * 100)} %` }))}
          />
          <div className="mt-4">
            <StatLine label="Conversión de consulta a reserva" value={data.funnel.conversion === null ? "—" : formatPercent(data.funnel.conversion)} />
            <StatLine label="Ticket promedio" value={data.funnel.ticket === null ? "—" : formatMoney(data.funnel.ticket)} />
            <StatLine label="Tiempo medio de cierre" value={data.funnel.cycle_days === null ? "—" : `${data.funnel.cycle_days} ${data.funnel.cycle_days === 1 ? "día" : "días"}`} />
          </div>
        </PanelCard>
) },
{ id: "incidents", title: "Incidencias abiertas", about: "Problemas en ruta sin resolver.", extra: true, node: (
<IncidentList rows={data.incidents} can={can} icon={ShieldAlert} />
) },
{ id: "channels", title: "Ventas por canal", about: "De dónde vienen las ventas del mes.", extra: true, node: (
<PanelCard icon={Gauge} title={`Ventas por canal en ${data.month}`}>
          <HBars empty="Aún no hay ventas este mes." rows={data.channels.map((row, index) => ({ key: row.label, label: row.label, value: row.sales, display: money(row.sales), tone: (["t1", "violet", "sun", "info", "t4"] as const)[index % 5] }))} />
        </PanelCard>
) },
{ id: "volume", title: "Consultas, cotizaciones y reservas", about: "Cantidad por mes.", extra: true, node: (
<PanelCard icon={Users} title="Consultas, cotizaciones y reservas">
          <p className="-mt-2 mb-3 text-[12.5px] text-fg-3">Volumen de los meses cerrados</p>
          <TrendBars labels={months.map((month) => month.label)} unit="count" series={[{ name: "Consultas", tone: "info", values: months.map((month) => month.leads) }, { name: "Cotizaciones", tone: "violet", values: months.map((month) => month.quotes) }, { name: "Reservas", tone: "sun", values: months.map((month) => month.reservations) }]} />
        </PanelCard>
) },
  ];
}

function managerBlocks(data: ManagerData, can: CanOpen): HomeBlock[] {
  const targets = data.targets;
  const salesPct = targets && targets.goal_sales > 0 ? (targets.sales / targets.goal_sales) * 100 : null;
  const marginPct = targets && targets.goal_margin > 0 ? (targets.margin / targets.goal_margin) * 100 : null;
  return [
{ id: "approvals", title: "Aprobaciones pendientes", about: "Descuentos y cambios que esperan tu decisión.", node: (
<PanelCard icon={BadgeCheck} title="Aprobaciones pendientes" aside={<PanelLink href="/aprobaciones/pendientes" can={can}>Bandeja</PanelLink>}>
        {data.approvals.by_type.length > 1 && (
          <div className="mb-4">
            <HBars empty="" rows={data.approvals.by_type.map((group) => ({ key: group.type, label: group.label, value: group.count, display: String(group.count), tone: "warn" }))} />
          </div>
        )}
        <RowList
          empty="No hay solicitudes esperando aprobación."
          items={data.approvals.items.map((item) => ({
            key: item.code,
            icon: BadgeCheck,
            tone: "warn",
            title: item.title,
            detail: [item.type, item.requester, item.subject, `nivel ${item.level}`].filter(Boolean).join(" · "),
            aside: (
              <>
                {item.amount !== null && <b className="font-mono">{formatMoney(item.amount, item.currency ?? "PEN")}</b>}
                {item.due_at && <span className="text-fg-3">vence {formatDateTime(item.due_at, false)}</span>}
              </>
            ),
          }))}
        />
        {(data.quote_approvals?.length ?? 0) > 0 && (
          <>
            <SubHeading>Cotizaciones fuera de política</SubHeading>
            <RowList
              empty=""
              items={(data.quote_approvals ?? []).map((item) => ({
                key: item.key,
                icon: FileText,
                tone: "warn",
                title: (
                  <MaybeLink href={`/cotizaciones/${item.target}`} can={can}>
                    {item.code} · {item.title}
                  </MaybeLink>
                ),
                detail: [item.requester, formatMoney(item.amount, item.currency), item.impact].filter(Boolean).join(" · "),
                aside: <ApproveQuoteAction item={item} />,
              }))}
            />
          </>
        )}
      </PanelCard>
) },
{ id: "targets", title: "Metas del mes", about: "Avance de ventas y ganancia frente a la meta.", node: (
<PanelCard icon={Target} title={targets ? `Metas de ${targets.period.toLowerCase()}` : "Metas del mes"} aside={<PanelLink href="/crm/metas" can={can}>Metas</PanelLink>}>
        {targets ? (
          <div className="flex flex-col gap-3">
            <div>
              <StatLine label={`Ventas frente a ${formatMoney(targets.goal_sales, "PEN", { compact: true })}`} value={salesPct === null ? "—" : formatPercent(salesPct, 0)} />
              <ProgressBar value={salesPct ?? 0} tone={(salesPct ?? 0) >= 100 ? "ok" : "warn"} />
            </div>
            <div>
              <StatLine label={`Margen frente a ${formatMoney(targets.goal_margin, "PEN", { compact: true })}`} value={marginPct === null ? "—" : formatPercent(marginPct, 0)} />
              <ProgressBar value={marginPct ?? 0} tone={(marginPct ?? 0) >= 100 ? "ok" : "warn"} />
            </div>
          </div>
        ) : (
          <p className="text-[13px] text-fg-3">Este mes no tiene metas por asesor vigentes.</p>
        )}
        <div className="mt-3">
          <StatLine label="Actividades vencidas del equipo" value={data.team.overdue_activities} tone={data.team.overdue_activities > 0 ? "bad" : undefined} />
          <StatLine label="Consultas nuevas sin contactar" value={data.team.uncontacted} />
          <StatLine label="Consultas sin asignar" value={data.team.unassigned} />
        </div>
      </PanelCard>
) },
{ id: "advisors", title: "Desempeño por asesor", about: "Ventas, seguimiento y conversión de cada persona.", wide: true, node: (
<PanelCard icon={Users} title="Desempeño por asesor" aside={<PanelLink href="/crm/oportunidades" can={can}>Oportunidades</PanelLink>}>
        <SimpleTable
          empty="No hay asesores activos."
          columns={[{ header: "Asesor" }, { header: "Consultas activas", align: "right" }, { header: "Ventas en curso", align: "right" }, { header: "Cotizaciones abiertas", align: "right" }, { header: "Vendido en el mes", align: "right" }, { header: "Conversión", align: "right" }, { header: "Margen medio", align: "right" }, { header: "Vencidas", align: "right" }]}
          rows={data.advisors.map((advisor) => ({
            key: advisor.name,
            cells: [
              <b key="name">{advisor.name}</b>,
              advisor.leads,
              `${money(advisor.pipeline)} (${advisor.open})`,
              advisor.quotes,
              money(advisor.sold),
              advisor.conversion === null ? "—" : formatPercent(advisor.conversion, 0),
              <span key="margin" className={advisor.margin !== null && advisor.margin < 15 ? "text-bad" : undefined}>
                {advisor.margin === null ? "—" : formatPercent(advisor.margin)}
              </span>,
              <span key="overdue" className={advisor.overdue > 0 ? "text-bad" : undefined}>
                {advisor.overdue}
              </span>,
            ],
          }))}
        />
        <p className="mt-2 text-[12px] text-fg-3">Conversión: oportunidades ganadas entre las cerradas. El margen medio usa la versión vigente de sus cotizaciones enviadas; bajo 15 % se marca en rojo.</p>
      </PanelCard>
) },
  ];
}
