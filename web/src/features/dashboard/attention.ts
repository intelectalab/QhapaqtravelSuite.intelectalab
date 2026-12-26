import type { AccountingData, ExecutiveData, FinanceData, OperationsData, QuoteRow, SalesData } from "@/lib/dashboard";
import type { IntegrationReadiness } from "@/lib/integrations";
import { pendingItems } from "@/lib/integrations";
import { formatMoney } from "@/lib/format";
import { plural } from "./panelFormat";

export interface AttentionItem {
  id: string;
  urgent: boolean;
  title: string;
  detail: string;
  href: string;
  action: string;
}

type Candidate = AttentionItem | false | null | undefined;

const DAY = 86_400_000;

export function daysUntil(today: string, date: string): number {
  return Math.round((new Date(`${date}T12:00:00`).getTime() - new Date(`${today}T12:00:00`).getTime()) / DAY);
}

const names = (items: string[]) => [...new Set(items)].slice(0, 2).join(" y ");

function clean(items: Candidate[]): AttentionItem[] {
  return items.filter((item): item is AttentionItem => Boolean(item));
}

function expiring(today: string, quotes: QuoteRow[]): QuoteRow[] {
  return quotes.filter((quote) => quote.valid_until !== null && daysUntil(today, quote.valid_until) >= 0 && daysUntil(today, quote.valid_until) <= 3);
}

export function executiveAttention(data: ExecutiveData): AttentionItem[] {
  const { receivable } = data.kpis;
  const team = data.manager?.team;
  const approvals = data.manager ? data.manager.approvals.items.length + (data.manager.quote_approvals?.length ?? 0) : 0;
  const soon = data.departures.filter((row) => daysUntil(data.today, row.date) >= 0 && daysUntil(data.today, row.date) <= 7);
  const noGuide = soon.filter((row) => !row.guide);
  const late = data.activities.filter((activity) => activity.status === "vencida");
  const quotes = expiring(data.today, data.quotes);
  return clean([
    data.critical && { id: "critical", urgent: true, title: `Incidencia crítica: ${data.critical.title}`, detail: data.critical.reservation ?? "Aún no está resuelta", href: `/operaciones/incidencias/${data.critical.code}`, action: "Resolver" },
    receivable.overdue_count > 0 && { id: "overdue", urgent: true, title: `${formatMoney(receivable.overdue)} vencidos por cobrar`, detail: `${plural(receivable.overdue_count, "cuota pasó", "cuotas pasaron")} su fecha de pago`, href: "/finanzas/cobros", action: "Ver cobros" },
    approvals > 0 && { id: "approvals", urgent: true, title: `${plural(approvals, "solicitud espera", "solicitudes esperan")} tu aprobación`, detail: names(data.manager!.approvals.items.map((item) => item.title)) || "Cotizaciones fuera de política", href: "/aprobaciones/pendientes", action: "Decidir" },
    noGuide.length > 0 && { id: "guide", urgent: true, title: `${plural(noGuide.length, "salida", "salidas")} de esta semana sin guía`, detail: names(noGuide.map((row) => row.product)), href: "/catalogo/salidas", action: "Asignar" },
    team && team.unassigned > 0 && { id: "unassigned", urgent: false, title: `${plural(team.unassigned, "consulta", "consultas")} sin asesor`, detail: "Nadie las está atendiendo", href: "/crm/leads", action: "Repartir" },
    quotes.length > 0 && { id: "quotes", urgent: false, title: `${plural(quotes.length, "cotización vence", "cotizaciones vencen")} en 3 días o menos`, detail: names(quotes.map((quote) => quote.client)), href: "/cotizaciones", action: "Ver" },
    late.length > 0 && { id: "late", urgent: false, title: "Hay actividades atrasadas en el equipo", detail: names(late.map((activity) => activity.subject)), href: "/crm/actividades", action: "Ver agenda" },
  ]);
}

export function salesAttention(data: SalesData): AttentionItem[] {
  const fresh = data.leads.filter((lead) => lead.status === "nuevo");
  const { activities, quotes } = data.kpis;
  return clean([
    fresh.length > 0 && { id: "new", urgent: true, title: `${plural(fresh.length, "persona espera", "personas esperan")} tu primera respuesta`, detail: names(fresh.map((lead) => lead.name)), href: "/crm/leads", action: "Responder" },
    activities.due > 0 && { id: "due", urgent: true, title: `${plural(activities.due, "actividad", "actividades")} para hoy o atrasadas`, detail: names(data.activities.due.map((activity) => activity.subject)), href: "/crm/actividades", action: "Ver agenda" },
    quotes.expiring > 0 && { id: "expiring", urgent: false, title: `${plural(quotes.expiring, "cotización vence", "cotizaciones vencen")} esta semana`, detail: names(data.expiring.map((quote) => quote.client)), href: "/cotizaciones", action: "Dar seguimiento" },
    data.can.take && data.pool.length > 0 && { id: "pool", urgent: false, title: `${plural(data.pool.length, "consulta libre", "consultas libres")} para tomar`, detail: names(data.pool.map((lead) => lead.name)), href: "/crm/leads", action: "Tomar" },
  ]);
}

export function operationsAttention(data: OperationsData): AttentionItem[] {
  const { kpis } = data;
  return clean([
    data.critical && { id: "critical", urgent: true, title: `Incidencia crítica: ${data.critical.title}`, detail: data.critical.reservation ?? "Aún no está resuelta", href: `/operaciones/incidencias/${data.critical.code}`, action: "Resolver" },
    kpis.assignments.within3 > 0 && { id: "assign", urgent: true, title: `${plural(kpis.assignments.within3, "servicio", "servicios")} en 3 días o menos sin guía, conductor o vehículo`, detail: names(data.assignments.map((row) => row.service)), href: "/operaciones/asignaciones", action: "Asignar" },
    kpis.unconfirmed.services > 0 && { id: "confirm", urgent: true, title: `${plural(kpis.unconfirmed.services, "servicio", "servicios")} sin confirmar por el proveedor`, detail: names(data.unconfirmed.map((group) => group.provider)), href: "/operaciones/ordenes", action: "Confirmar" },
    kpis.vouchers.to_issue > 0 && { id: "vouchers", urgent: false, title: `${plural(kpis.vouchers.to_issue, "voucher", "vouchers")} por emitir`, detail: "El proveedor ya confirmó", href: "/operaciones/vouchers", action: "Emitir" },
    kpis.incidents.open > 0 && !data.critical && { id: "incidents", urgent: false, title: plural(kpis.incidents.open, "incidencia abierta", "incidencias abiertas"), detail: names(data.incidents.map((row) => row.title)), href: "/operaciones/incidencias", action: "Revisar" },
  ]);
}

export function financeAttention(data: FinanceData): AttentionItem[] {
  const { kpis } = data;
  const late = data.payables.filter((row) => row.overdue);
  return clean([
    kpis.to_validate.count > 0 && { id: "validate", urgent: true, title: `${plural(kpis.to_validate.count, "pago", "pagos")} por validar, ${formatMoney(kpis.to_validate.amount)}`, detail: "La deuda no baja hasta que los valides", href: "/finanzas/pagos", action: "Validar" },
    kpis.receivable.overdue_count > 0 && { id: "overdue", urgent: true, title: `${formatMoney(kpis.receivable.overdue)} vencidos por cobrar`, detail: names(data.overdue.map((row) => row.client)), href: "/finanzas/cobros", action: "Cobrar" },
    kpis.payables.count > 0 && { id: "payables", urgent: late.length > 0, title: `${formatMoney(kpis.payables.amount)} por pagar en 7 días`, detail: late.length > 0 ? `Ya vencido: ${names(late.map((row) => row.provider ?? row.code))}` : names(data.payables.map((row) => row.provider ?? row.code)), href: "/finanzas/proveedores", action: "Programar" },
    data.commissions.length > 0 && { id: "commissions", urgent: false, title: "Hay comisiones por aprobar", detail: names(data.commissions.map((row) => row.beneficiary ?? row.code)), href: "/finanzas/comisiones", action: "Revisar" },
  ]);
}

export function accountingAttention(data: AccountingData): AttentionItem[] {
  const { kpis, close } = data;
  const failing = close.checks.filter((check) => !check.ok && !check.manual);
  return clean([
    kpis.observed.count > 0 && { id: "observed", urgent: true, title: plural(kpis.observed.count, "comprobante observado o rechazado", "comprobantes observados o rechazados"), detail: names(data.observed.map((row) => row.number)), href: "/finanzas/facturacion", action: "Corregir" },
    kpis.undocumented.count > 0 && { id: "undocumented", urgent: true, title: `${plural(kpis.undocumented.count, "cobro", "cobros")} sin comprobante, ${formatMoney(kpis.undocumented.amount)}`, detail: names(data.undocumented.map((row) => row.reservation ?? row.code)), href: "/finanzas/facturacion", action: "Emitir" },
    close.status !== "cerrado" && failing.length > 0 && { id: "close", urgent: false, title: `${plural(failing.length, "control falta", "controles faltan")} para cerrar ${close.label.toLowerCase()}`, detail: names(failing.map((check) => check.label)), href: "/finanzas/cierre", action: "Ver cierre" },
  ]);
}

export function setupAttention(readiness: IntegrationReadiness | null): AttentionItem[] {
  const pending = pendingItems(readiness);
  if (!readiness?.can_manage || pending.length === 0) return [];
  return [{ id: "setup", urgent: false, title: `Falta conectar ${names(pending.map((item) => item.label))}`, detail: "Hasta entonces esas funciones no envían nada", href: "/admin/integraciones", action: "Conectar" }];
}
