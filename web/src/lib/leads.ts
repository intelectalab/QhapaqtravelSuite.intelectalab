import type { ActivityItem } from "./activities";
import type { AttributionView } from "./attribution";
import type { RecordEvent } from "./history";
import { statusLabel } from "./tone";

export type LeadStatus = "nuevo" | "contactado" | "calificado" | "convertido" | "duplicado" | "descartado";

const LEAD_STATUS_LABEL: Record<LeadStatus, string> = {
  nuevo: "Nueva",
  contactado: "Contactada",
  calificado: "Calificada",
  convertido: "Convertida",
  duplicado: "Duplicada",
  descartado: "Descartada",
};

export const leadStatusLabel = (status: string): string => LEAD_STATUS_LABEL[status as LeadStatus] ?? statusLabel(status);

export interface LeadRow {
  code: string;
  name: string;
  given_names?: string | null;
  paternal_surname?: string | null;
  maternal_surname?: string | null;
  company: string | null;
  email: string | null;
  phone: string | null;
  source: string;
  channel: string;
  interest: string;
  destination: string | null;
  destination_id: string | null;
  travel_date: string | null;
  pax: number;
  score: number;
  quality: number;
  intent: LeadIntent;
  status: LeadStatus;
  lock_version: number;
  codes: { source: string; channel: string; interest: string };
  unclassified: ClassificationField[];
  response_clock: ResponseClock | null;
  owner_id: string | null;
  owner: { name: string; color: string | null } | null;
  created_at: string;
}

export interface LeadDetail extends LeadRow {
  notes: string | null;
  attribution: AttributionView | null;
  product: { id: string; code: string; name: string } | null;
  bant: { budget: number; authority: number; need: number; timeline: number; score: number; declared_amount: string | null; currency: string | null; notes: string | null; qualified_at: string; qualified_by: string | null } | null;
  validated_at: string | null;
  assigned_at: string | null;
  first_contact_at: string | null;
  discard_reason: string | null;
  discard_detail: string | null;
  discarded_at: string | null;
  discarded_from: "nuevo" | "contactado" | "calificado" | null;
  duplicate_of: { type: "lead" | "client"; code: string; name: string } | null;
  duplicates: LeadMatch[];
  absorbed: { code: string; name: string }[];
  activities: ActivityItem[];
  history: RecordEvent[];
  converted: {
    at: string | null;
    client: { code: string; name: string };
    opportunity: { code: string; title: string; stage: string; amount: string; currency: string } | null;
  } | null;
}

export type ClassificationField = "channel" | "source" | "interest";

export const UNCLASSIFIED = "sin_clasificar";

export const CLASSIFICATION_LABEL: Record<ClassificationField, string> = { channel: "canal", source: "fuente", interest: "interés" };

export const missingText = (fields: ClassificationField[]) => {
  const labels = fields.map((field) => CLASSIFICATION_LABEL[field]);
  const last = labels[labels.length - 1] ?? "";
  return labels.length > 1 ? `${labels.slice(0, -1).join(", ")} ${/^h?i/i.test(last) ? "e" : "y"} ${last}` : last;
};

export interface ResponseClock {
  stage: "despacho" | "respuesta";
  started_at: string;
  due_at: string;
  minutes: number;
  late: boolean;
  escalated: boolean;
}

export type IntentSignalKey = "travel" | "group" | "returning" | "ticket" | "source";

export interface IntentSignal {
  key: IntentSignalKey;
  label: string;
  points: number;
  max: number;
  detail: string;
}

export interface LeadIntent {
  score: number;
  level: "alta" | "media" | "baja";
  signals: IntentSignal[];
}

export const INTENT_LEVEL: Record<LeadIntent["level"], { label: string; tone: "ok" | "sun" | "mute" }> = {
  alta: { label: "Intención alta", tone: "ok" },
  media: { label: "Intención media", tone: "sun" },
  baja: { label: "Intención baja", tone: "mute" },
};

export interface LeadSettings {
  values: { capture_mode: "minimo" | "completo"; sla_enabled: boolean; dispatch_minutes: number; response_minutes: number; escalate: boolean; channel_minutes: Record<string, number>; intent_weights: Record<IntentSignalKey, number> };
  defaults: LeadSettings["values"];
  options: { capture_mode: { value: string; label: string }[]; channels: { code: string; label: string }[]; intent_signals: { key: IntentSignalKey; label: string }[] };
  limits: { min: number; max: number; max_weight: number };
  lock_version: number;
  updated_at: string | null;
  updated_by: string | null;
  can: { manage: boolean };
}

export interface ResponseFigure {
  median_minutes: number | null;
  count: number;
}

export interface ResponseTimes {
  days: number;
  periods: number[];
  response: ResponseFigure;
  dispatch: ResponseFigure;
  by_advisor: ({ id: string; name: string; color: string | null } & ResponseFigure)[];
  by_channel: ({ code: string; label: string } & ResponseFigure)[];
}

export const formatMinutes = (minutes: number | null) => {
  if (minutes === null) return "Sin datos";
  if (minutes < 60) return `${Math.round(minutes)} min`;
  const hours = Math.floor(minutes / 60);
  const rest = Math.round(minutes % 60);
  return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`;
};

export function scoreTone(score: number): "ok" | "sun" | "mute" {
  return score >= 70 ? "ok" : score >= 40 ? "sun" : "mute";
}

export interface CatalogItem {
  code: string;
  label: string;
  requires_detail: boolean;
}

export type CatalogKind = "lead_source" | "lead_channel" | "lead_interest" | "client_segment" | "activity_type" | "discard_reason" | "lost_reason";

export interface CatalogDestination {
  id: string;
  name: string;
  type: string;
  path: string;
}

export interface CatalogProduct {
  id: string;
  code: string;
  name: string;
}

export type CrmCatalogs = Record<CatalogKind, CatalogItem[]> & { destinations: CatalogDestination[]; products: CatalogProduct[] };

export const catalogOptions = (items: CatalogItem[]) => items.map((item) => ({ value: item.code, label: item.label }));

export const classifiedOptions = (items: CatalogItem[]) => catalogOptions(items.filter((item) => item.code !== UNCLASSIFIED));

export const classifiedCode = (code: string | undefined) => (code === UNCLASSIFIED ? "" : code);

export const destinationOptions = (items: CatalogDestination[]) => items.map((item) => ({ value: item.id, label: item.name, hint: item.path }));

export const productOptions = (items: CatalogProduct[]) => items.map((item) => ({ value: item.id, label: item.name, hint: item.code }));

export interface LeadMatch {
  type: "lead" | "client";
  id: string;
  code: string;
  name: string;
  status: string;
  by: ("email" | "phone")[];
  mergeable: boolean;
}

export interface DuplicateMatch {
  type: "lead" | "client";
  code: string;
  name: string;
  status: string;
}

export const BANT_LEVELS = [
  { value: "0", label: "No" },
  { value: "10", label: "Poco" },
  { value: "18", label: "Bastante" },
  { value: "25", label: "Sí, claramente" },
];

export interface Advisor {
  id: string;
  name: string;
  color: string | null;
}
