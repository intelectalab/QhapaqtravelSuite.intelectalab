"use client";

import { CalendarPlus, Mail, Phone, PhoneCall, Tags, Target, TimerOff } from "lucide-react";
import Link from "next/link";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import { useCan, useOptionalMe } from "@/components/shell/SessionProvider";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { Avatar } from "@/components/ui/Avatar";
import { Badge, StatusBadge } from "@/components/ui/Badge";
import { formatDate, shortName, TIME_ZONE } from "@/lib/format";
import type { CsvExport } from "@/lib/csv";
import { leadStatusLabel, INTENT_LEVEL, missingText, scoreTone, type CrmCatalogs, type LeadRow } from "@/lib/leads";
import { ME, type SavedViewsOverview } from "@/lib/saved-views";
import { LeadDiscardAction } from "./LeadEditActions";
import { ResponseClockBadge } from "./ResponseClock";

const OPEN = ["nuevo", "contactado", "calificado"];
import { toneStyle } from "@/lib/tone";

const leadHref = (lead: LeadRow) => `/crm/leads/${lead.code}`;

const unique = (values: string[]) => [...new Set(values)].sort((a, b) => a.localeCompare(b, "es")).map((value) => ({ value, label: value }));

export function ScoreMeter({ score, tone, title }: { score: number; tone?: "ok" | "sun" | "mute"; title?: string }) {
  return (
    <span style={toneStyle(tone ?? scoreTone(score))} className="flex items-center gap-2" title={title}>
      <span className="h-1.5 w-12 overflow-hidden rounded-full bg-surface-2">
        <span className="block h-full rounded-full bg-[var(--tint)]" style={{ width: `${score}%` }} />
      </span>
      <span className="font-mono text-[12.5px] font-semibold text-[var(--tint)]">{score}</span>
    </span>
  );
}

const buildColumns = (catalogs: CrmCatalogs | null): Column<LeadRow>[] => [
  {
    id: "lead",
    header: "Consulta",
    mobile: "title",
    cell: (lead) => (
      <div className="flex items-center gap-3">
        <Avatar name={lead.name} />
        <div className="min-w-0">
          <Link href={leadHref(lead)} className="font-semibold hover:underline">
            {lead.name}
          </Link>
          <small className="block text-xs text-fg-3">
            {lead.code}
            {lead.company ? ` · ${lead.company}` : ""}
          </small>
          {lead.unclassified.length > 0 && (
            <span title={`Falta ${missingText(lead.unclassified)}. Se completa al editarla o al calificarla.`} className="mt-1 inline-flex">
              <Badge tone="warn" testId="lead-unclassified">
                Sin clasificar
              </Badge>
            </span>
          )}
        </div>
      </div>
    ),
  },
  {
    id: "contact",
    header: "Contacto",
    wideOnly: true,
    cell: (lead) =>
      lead.email || lead.phone ? (
        <span className="flex flex-col gap-0.5 text-[12.5px] leading-tight text-fg-2">
          {lead.email && (
            <span className="flex items-center gap-1.5 truncate">
              <Mail size={12} className="flex-none text-fg-3" />
              {lead.email}
            </span>
          )}
          {lead.phone && (
            <span className="flex items-center gap-1.5">
              <Phone size={12} className="flex-none text-fg-3" />
              {lead.phone}
            </span>
          )}
        </span>
      ) : (
        <span className="text-[12.5px] text-fg-3">Sin datos</span>
      ),
  },
  {
    id: "source",
    header: "Fuente",
    wideOnly: true,
    cell: (lead) => (
      <span className="leading-tight">
        <b className="block font-medium">{lead.source}</b>
        <span className="text-xs text-fg-3">{lead.channel}</span>
      </span>
    ),
  },
  {
    id: "interest",
    header: "Interés",
    wrap: true,
    cell: (lead) => (
      <span className="leading-tight">
        <b className="block font-medium">{lead.interest}</b>
        <span className="text-xs text-fg-3">
          {lead.destination ?? "Sin destino"}
          {lead.travel_date ? ` · ${formatDate(lead.travel_date)}` : ""}
          {lead.pax > 0 ? ` · ${lead.pax} pasajeros` : ""}
        </span>
      </span>
    ),
  },
  {
    id: "intent",
    header: "Intención",
    cell: (lead) => (
      <ScoreMeter
        score={lead.intent.score}
        tone={INTENT_LEVEL[lead.intent.level].tone}
        title={`${INTENT_LEVEL[lead.intent.level].label}: ${lead.intent.signals.filter((signal) => signal.points > 0).map((signal) => `${signal.detail} (+${signal.points})`).join(", ") || "ninguna señal suma todavía"}`}
      />
    ),
  },
  {
    id: "owner",
    header: "Responsable",
    cell: (lead) =>
      lead.owner ? (
        <span className="flex items-center gap-2 text-[13px]">
          <Avatar name={lead.owner.name} size="xs" solid className="max-md:hidden" />
          {shortName(lead.owner.name)}
        </span>
      ) : (
        <Badge tone="warn">Sin asignar</Badge>
      ),
  },
  {
    id: "status",
    header: "Estado",
    cell: (lead) => (
      <span className="flex flex-col items-start gap-1">
        <StatusBadge status={lead.status} label={leadStatusLabel(lead.status)} />
        <ResponseClockBadge clock={lead.response_clock} />
      </span>
    ),
  },
  { id: "received", header: "Recibido", wideOnly: true, cell: (lead) => <span className="text-[13px] text-fg-2">{formatDate(lead.created_at)}</span> },
  {
    id: "actions",
    header: "",
    mobile: "hidden",
    align: "right",
    cell: (lead) => (
      <RowActions>
        <RowIcon tone="view" label="Ver ficha" href={leadHref(lead)} />
        {catalogs &&
          (OPEN.includes(lead.status) ? (
            <>
              <RowIcon tone="edit" label="Editar" href={`${leadHref(lead)}?editar=1`} />
              <LeadDiscardAction lead={lead} catalogs={catalogs} iconOnly />
            </>
          ) : (
            <>
              <RowIcon tone="edit" label="Editar" disabledHint={lead.status === "convertido" ? "Ya se convirtió" : "Reábrela desde su ficha para editarla"} />
              <RowIcon tone="delete" label="Descartar" disabledHint={lead.status === "convertido" ? "Ya se convirtió" : "Ya está fuera del recorrido"} />
            </>
          ))}
      </RowActions>
    ),
  },
];

const limaDay = (value: Date) => value.toLocaleDateString("en-CA", { timeZone: TIME_ZONE });

const buildMetrics = (today: string): MetricFilter<LeadRow>[] => [
  { id: "today", label: "Nuevas hoy", icon: <CalendarPlus size={19} />, info: <p>Consultas registradas hoy, en la hora de la agencia, por cualquier fuente.</p>, matches: (lead) => limaDay(new Date(lead.created_at)) === today },
  { id: "new", label: "Sin contactar", icon: <PhoneCall size={19} />, info: <p>Consultas nuevas: nadie las contactó todavía.</p>, matches: (lead) => lead.status === "nuevo" },
  {
    id: "late",
    label: "Fuera de plazo",
    icon: <TimerOff size={19} />,
    info: <p>Consultas abiertas que pasaron el plazo sin asignarse o, ya asignadas, sin primer contacto. Los plazos se fijan en Ajustes de consultas, por agencia y por canal.</p>,
    matches: (lead) => lead.response_clock?.late === true,
  },
  {
    id: "unclassified",
    label: "Sin clasificar",
    icon: <Tags size={19} />,
    info: <p>Consultas abiertas a las que les falta canal, fuente o interés. Se registran así para no perder el contacto; hay que completarlas para calificarlas.</p>,
    matches: (lead) => lead.unclassified.length > 0 && ["nuevo", "contactado", "calificado"].includes(lead.status),
  },
  { id: "qualified", label: "Calificadas", icon: <Target size={19} />, info: <p>Consultas calificadas como venta posible, listas para convertirse en cliente y oportunidad.</p>, matches: (lead) => lead.status === "calificado" },
];

const csv: CsvExport<LeadRow> = {
  fileName: "consultas",
  permission: "reports.view",
  columns: [
    { header: "Código", value: (lead) => lead.code },
    { header: "Nombre", value: (lead) => lead.name },
    { header: "Empresa", value: (lead) => lead.company },
    { header: "Correo", value: (lead) => lead.email },
    { header: "Teléfono", value: (lead) => lead.phone },
    { header: "Fuente", value: (lead) => lead.source },
    { header: "Canal", value: (lead) => lead.channel },
    { header: "Interés", value: (lead) => lead.interest },
    { header: "Destino", value: (lead) => lead.destination },
    { header: "Fecha de viaje", value: (lead) => lead.travel_date, type: "date" },
    { header: "Pasajeros", value: (lead) => lead.pax, type: "number" },
    { header: "Intención de compra", value: (lead) => lead.intent.score, type: "number" },
    { header: "Calidad del dato", value: (lead) => lead.quality, type: "number" },
    { header: "Puntaje", value: (lead) => lead.score, type: "number" },
    { header: "Responsable", value: (lead) => lead.owner?.name ?? "Sin asignar" },
    { header: "Estado", value: (lead) => leadStatusLabel(lead.status) },
    { header: "Recibido", value: (lead) => lead.created_at, type: "datetime" },
  ],
};

const sorts: SortOption<LeadRow>[] = [
  { id: "received", label: "Fecha de ingreso", type: "date", value: (lead) => lead.created_at },
  { id: "intent", label: "Intención de compra", type: "number", value: (lead) => lead.intent.score },
  { id: "quality", label: "Calidad del dato", type: "number", value: (lead) => lead.quality },
  { id: "travel", label: "Fecha de viaje", type: "date", value: (lead) => lead.travel_date },
  { id: "name", label: "Nombre", type: "text", value: (lead) => lead.name },
];

export function LeadsTable({ leads, catalogs, savedViews }: { leads: LeadRow[]; catalogs: CrmCatalogs | null; savedViews?: SavedViewsOverview | null }) {
  const canManage = useCan("crm.leads.manage");
  const me = useOptionalMe();
  const filters: FilterConfig<LeadRow>[] = [
    { id: "open", label: "Situación", options: [{ value: "abierto", label: "Abiertas" }, { value: "cerrado", label: "Cerradas" }], value: (lead) => (OPEN.includes(lead.status) ? "abierto" : "cerrado") },
    { id: "status", label: "Estado", options: unique(leads.map((lead) => lead.status)).map((option) => ({ ...option, label: leadStatusLabel(option.value) })), value: (lead) => lead.status },
    { id: "source", label: "Fuente", options: unique(leads.map((lead) => lead.source)), value: (lead) => lead.source },
    {
      id: "owner",
      label: "Responsable",
      options: [{ value: ME, label: "Míos" }, { value: "__none", label: "Sin asignar" }, ...unique(leads.flatMap((lead) => (lead.owner ? [lead.owner.name] : [])))],
      value: (lead) => (lead.owner ? [lead.owner.name, ...(me && lead.owner_id === me.id ? [ME] : [])] : "__none"),
    },
  ];

  return (
    <DataTable
      screen="leads"
      rows={leads}
      columns={buildColumns(canManage ? catalogs : null)}
      getKey={(lead) => lead.code}
      entityLabel="consultas"
      searchText={(lead) => `${lead.name} ${lead.company ?? ""} ${lead.email ?? ""} ${lead.phone ?? ""} ${lead.code} ${lead.destination ?? ""}`}
      searchPlaceholder="Buscar nombre, empresa, correo o teléfono"
      metrics={buildMetrics(limaDay(new Date()))}
      csv={csv}
      filters={filters}
      sorts={sorts}
      savedViews={savedViews}
    />
  );
}
