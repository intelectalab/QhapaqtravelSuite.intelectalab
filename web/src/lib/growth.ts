import type { Tone } from "@/lib/tone";

export type Labels = Record<string, string>;

export interface Option {
  value: string;
  label: string;
}

export interface AiRequest {
  id: string;
  kind: string;
  kind_label: string;
  status: "pending" | "completed" | "failed" | "applied" | "discarded";
  prompt: string;
  source: { type: string; label: string; code: string | null } | null;
  text: string | null;
  tokens_in: number;
  tokens_out: number;
  cost_usd: string;
  error: string | null;
  created_at: string;
  applied_at: string | null;
  apply_impact?: AiApplyImpact | null;
  draft?: AiDraft | null;
  quote_code?: string | null;
  can_build_quote?: boolean;
}

export interface AiDraftProduct {
  code: string;
  name: string;
  destination: string | null;
  duration: { value: number; unit: string };
  price_from: { amount: string; currency: string; segment?: string; channel?: string } | null;
}

export interface AiDraft {
  title: string | null;
  pending: string[];
  notes: string;
  days?: { day: number; title: string; detail: string; product_code: string | null }[];
  pax?: number;
  items?: { product_code: string; name: string; quantity: number }[];
  text?: string | null;
  products?: Record<string, AiDraftProduct>;
}

export interface AiApplyImpact {
  level: "warning" | "danger";
  status: string;
  current_version: number;
  new_version: number;
  message: string;
  warning: string | null;
}

export interface AiUsage {
  enabled: boolean;
  month: string;
  plan: string;
  used: number;
  limit: number | null;
  remaining: number | null;
  exhausted: boolean;
  pct: number;
  warning: boolean;
  by_kind: Record<string, number>;
  tokens_in: number;
  tokens_out: number;
  cost_usd: string;
  recent: AiRequest[];
  kinds: Labels;
  sources: Labels;
  extra?: number;
  pack_offer?: { requests: number; price: string; currency: string } | null;
}

export interface WhatsappTemplate {
  id: string;
  name: string;
  lang: string;
  category: string;
  category_label: string;
  purpose: string;
  purpose_label: string;
  body: string;
  variables: string[];
  meta_template_id: string | null;
  status: "borrador" | "enviada" | "aprobada" | "rechazada" | "pausada";
  status_label: string;
  rejected_reason: string | null;
  updated_at: string;
  updated_by: string | null;
}

export interface WhatsappOverview {
  enabled: boolean;
  account: { name: string; phone: string | null; status: string; mode: string } | null;
  kpis: { total: number; approved: number; in_review: number; rejected: number };
  templates: WhatsappTemplate[];
  catalogs: { categories: Labels; purposes: Labels; statuses: Labels; langs: Labels };
}

export interface RecoveryFlow {
  code: string;
  name: string;
  trigger_kind: "cart" | "quote";
  trigger_label: string;
  delay_minutes: number;
  channel: "email" | "whatsapp";
  channel_label: string;
  template_ref: string;
  max_attempts: number;
  include_payment_link: boolean;
  active: boolean;
  stats: { attempts: number; scheduled: number; sent: number; recovered: number; recovered_amount: string | null; rate: number | null };
  steps: RecoveryStep[];
}

export interface RecoveryStep {
  attempt_no: number;
  sent: number;
  opened: number;
  clicked: number;
  recovered: number;
  revenue: string | null;
  rate: number | null;
}

export interface RecoveryFunnel {
  abandoned: number;
  identified: number;
  contacted: number;
  opened: number;
  clicked: number;
  recovered: number;
  revenue: string | null;
  rates: { identify: number | null; contact: number | null; recovery: number | null; overall: number | null };
}

export interface RecoveryOverview {
  enabled: boolean;
  kpis: { active: number; scheduled: number; sent: number; recovered: number; recovered_amount: string | null };
  funnels: { cart: RecoveryFunnel; quote: RecoveryFunnel; abandoned_minutes: number };
  flows: RecoveryFlow[];
  options: { email: Option[]; whatsapp: (Option & { approved: boolean })[] };
  catalogs: { triggers: Labels; channels: Labels; statuses: Labels };
}

export interface RecoveryAttempt {
  id: string;
  flow: { code: string; name: string; channel: string };
  origin: { type: string; label: string; code: string | null };
  client: string | null;
  to: string;
  attempt_no: number;
  scheduled_at: string;
  sent_at: string | null;
  status: string;
  status_label: string;
  reservation: string | null;
  recovered_amount: string | null;
}

export interface CatalogImportSummary {
  code: string;
  source_type: string;
  source_label: string;
  source: string | null;
  status: string;
  status_label: string;
  products_detected: number;
  products_created: number;
  created_at: string;
  created_by: string | null;
}

export interface ImportedProduct {
  key: string;
  name: string;
  destination: string | null;
  duration_days: number;
  price: string | null;
  currency: string;
  confidence: number;
  created_code: string | null;
  destination_known: boolean;
  place?: string | null;
  checks?: Record<string, boolean> | null;
}

export const importRunning = (status: string) => status === "en_cola" || status === "procesando";

export interface CatalogImportDetail extends CatalogImportSummary {
  error: string | null;
  checks?: Record<string, string>;
  products: ImportedProduct[];
}

export interface ImportsOverview {
  enabled: boolean;
  kpis: { total: number; review: number; detected: number; created: number };
  imports: CatalogImportSummary[];
  catalogs: { sources: Labels; statuses: Labels };
}

export interface PriceRule {
  code: string;
  name: string;
  product: { code: string; name: string } | null;
  basis: string;
  basis_label: string;
  conditions: Record<string, unknown>;
  adjust_pct: string;
  floor_pct: string;
  ceiling_pct: string;
  priority: number;
  channels: string[];
  valid_from: string | null;
  valid_to: string | null;
  active: boolean;
  lock_version: number;
}

export interface PriceRulesPage {
  data: PriceRule[];
  meta: {
    enabled: boolean;
    counts: { total: number; active: number; inactive: number };
    catalogs: { bases: Labels; channels: Labels; conditions: Record<string, string[]> };
    products: Option[];
  };
}

export interface PriceSimulation {
  base_price: string;
  currency: string;
  applied: { code: string; name: string; basis: string; adjust_pct: string; priority: number }[];
  cumulative_pct: string;
  floor_pct: string;
  ceiling_pct: string;
  final_pct: string;
  clamped: boolean;
  final_price: string;
  days_before: number;
}

export interface OtaConnection {
  code: string;
  ota: string;
  ota_label: string;
  name: string;
  account_ref: string | null;
  has_credentials: boolean;
  public_token: string;
  client: { code: string; name: string } | null;
  commission_pct: string;
  markup_pct: string;
  settlement_tolerance: string;
  sync_availability: boolean;
  status: "borrador" | "conectado" | "pausado" | "error" | "desconectado";
  status_label: string;
  ready: boolean;
  guide: { protocol: string; endpoint: string; steps: string[] };
  last_sync_at: string | null;
  last_inbound_at: string | null;
  last_error: string | null;
  lock_version: number;
  mappings: { total: number; active: number };
  bookings: { total: number; failed: number };
}

export interface OtaOverview {
  enabled: boolean;
  kpis: { connected: number; mapped: number; bookings_30: number; errors: number; pending_cancellations: number };
  connections: OtaConnection[];
  otas: OtaAvailableChannel[];
  clients?: Option[];
  catalogs: { otas: Labels; statuses: Labels; price_modes: Labels; mapping_statuses: Labels; booking_statuses: Labels; cancel_statuses: Labels };
}

export interface OtaAvailableChannel {
  value: string;
  label: string;
  real: boolean;
  ready: boolean;
  state_label: string;
  protocol: string | null;
  needs_key: boolean;
  needs_account: boolean;
  issues_token: boolean;
  account_label: string;
  key_label: string;
  activation: string | null;
}

export interface OtaMapping {
  product: { code: string; name: string };
  ota_product_ref: string;
  ota_option_ref: string | null;
  price_mode: string;
  price_mode_label: string;
  fixed_price: string | null;
  allotment: number | null;
  stop_sale: boolean;
  status: string;
  status_label: string;
  last_sync_at: string | null;
  last_error: string | null;
}

export interface OtaBooking {
  id: string;
  ota_booking_ref: string;
  ota_alt_ref: string | null;
  connection: { code: string; name: string; ota: string; ota_label: string };
  product: { code: string; name: string } | null;
  reservation: string | null;
  travel_date: string | null;
  pax: number | null;
  gross_amount: string | null;
  net_amount: string | null;
  sale_amount: string | null;
  payout_amount: string | null;
  commission_amount: string | null;
  commission_pct: string;
  currency: string | null;
  customer: OtaCustomer | null;
  convertible: boolean;
  source: "webhook" | "api" | null;
  status: string;
  status_label: string;
  ota_cancel_status: "pendiente" | "hecha" | "confirmada" | null;
  ota_cancel_label: string | null;
  ota_cancel_note: string | null;
  error: string | null;
  received_at: string;
}

export interface OtaCustomer {
  name: string | null;
  email: string | null;
  client: { code: string; name: string } | null;
  creatable: boolean;
}

export interface OtaConversion {
  id: string;
  ota_booking_ref: string;
  status: string;
  status_label: string;
  reservation: string | null;
  error: string | null;
}

export function otaConversionNote(booking: Pick<OtaBooking, "customer">): string {
  const customer = booking.customer;
  if (customer?.client) return `${customer.client.name} ya es tu cliente: se usa si no eliges otro.`;
  if (customer?.creatable) return `Se registra a ${customer.name ?? "el viajero"} como cliente nuevo con los datos que envió la OTA.`;
  if (customer?.name) return `La OTA envió a ${customer.name} sin documento: elige el cliente de tu cartera.`;
  return "La OTA no envió datos del viajero: elige el cliente de tu cartera.";
}

export interface MarketKpis {
  published: number;
  partners: number;
  pending: number;
  sold_month: number;
  bought_month: number;
}

export interface MarketListing {
  id: string;
  title: string;
  destination: string | null;
  summary: string | null;
  currency: string;
  from_price: string | null;
  net_price: string | null;
  reseller_commission_pct: string;
  status: string;
  status_label: string;
  seller: string | null;
  product_code: string | null;
  partnership: string | null;
}

export interface MarketListings {
  enabled: boolean;
  joined: boolean;
  default_commission_pct: number;
  platform_fee_pct: string;
  kpis: MarketKpis;
  listings: MarketListing[];
  products: Option[];
  clients: (Option & { hint?: string })[];
}

export interface MarketPartnership {
  id: string;
  role: "vendedor" | "revendedor";
  partner: string;
  status: string;
  status_label: string;
  commission_pct: string;
  platform_fee_pct: string;
  payment_terms: string;
  credit_limit: string | null;
  requested_at: string;
  actions: string[];
}

export interface MarketOrder {
  id: string;
  code: string;
  reservation: string | null;
  role: "venta" | "compra";
  partner: string;
  listing: { title: string; destination: string | null };
  gross_amount: string;
  commission_amount: string;
  platform_fee_amount: string;
  currency: string;
  status: string;
  status_label: string;
  created_at: string;
  settlement: string | null;
}

export interface MarketSettlementOrder {
  code: string;
  title: string;
  reservation: string | null;
  gross_amount: string;
  net_amount: string;
  created_at: string;
}

export interface MarketSettlement {
  id: string;
  code: string;
  period_kind: string;
  period_label: string;
  period_from: string;
  period_to: string;
  currency: string;
  orders_count: number;
  gross_amount: string;
  commission_amount: string;
  net_amount: string;
  created_at: string;
  role: "vendedor" | "revendedor";
  partner: string;
  platform_fee_amount: string | null;
  fee_status: string | null;
  fee_status_label: string | null;
  balance: { amount: string; paid: string; pending: string; kind: "cobrar" | "pagar" } | null;
  orders: MarketSettlementOrder[];
}

export interface MarketSettlements {
  settlements: MarketSettlement[];
  policy: { period: string; period_label: string; fee_pct: string; next_run: string };
}

export const STATUS_TONES: Record<string, Tone> = {
  aprobada: "ok",
  activa: "ok",
  activo: "ok",
  conectado: "ok",
  publicado: "ok",
  confirmada: "ok",
  importado: "ok",
  recuperado: "ok",
  completed: "info",
  applied: "ok",
  enviada: "sun",
  enviado: "info",
  revision: "sun",
  solicitada: "sun",
  pendiente: "sun",
  programado: "info",
  procesando: "info",
  en_cola: "info",
  pending: "info",
  borrador: "mute",
  pausada: "mute",
  pausado: "mute",
  suspendida: "mute",
  descartado: "mute",
  discarded: "mute",
  cancelado: "mute",
  retirado: "mute",
  desconectado: "mute",
  terminada: "mute",
  recibida: "info",
  liquidada: "violet",
  facturada: "ok",
  por_facturar: "sun",
  sin_cargo: "mute",
  solo_registro: "info",
  rechazada: "bad",
  error: "bad",
  fallido: "bad",
  failed: "bad",
  cancelada: "bad",
};

export const toneOf = (status: string): Tone => STATUS_TONES[status] ?? "mute";

export const labelOptions = (labels: Labels): Option[] => Object.entries(labels).map(([value, label]) => ({ value, label }));

export function delayLabel(minutes: number): string {
  if (minutes % 1440 === 0) return `${minutes / 1440} ${minutes === 1440 ? "día" : "días"}`;
  if (minutes % 60 === 0) return `${minutes / 60} ${minutes === 60 ? "hora" : "horas"}`;
  return `${minutes} min`;
}

const MONTHS = ["ene", "feb", "mar", "abr", "may", "jun", "jul", "ago", "set", "oct", "nov", "dic"];

function monthDay(value: string): string {
  const [month, day] = value.split("-").map(Number);
  return MONTHS[month - 1] && day ? `${day} ${MONTHS[month - 1]}` : value;
}

export function conditionLabel(basis: string, conditions: Record<string, unknown>): string {
  const pct = (value: unknown) => `${Math.round(Number(value) * 100)} %`;
  const days = ["", "lun", "mar", "mié", "jue", "vie", "sáb", "dom"];
  const parts: string[] = [];
  if (conditions.occupancy_gte !== undefined) parts.push(`ocupación desde ${pct(conditions.occupancy_gte)}`);
  if (conditions.occupancy_lte !== undefined) parts.push(`ocupación hasta ${pct(conditions.occupancy_lte)}`);
  if (conditions.demand_gte !== undefined) parts.push(`demanda desde ${pct(conditions.demand_gte)}`);
  if (conditions.demand_lte !== undefined) parts.push(`demanda hasta ${pct(conditions.demand_lte)}`);
  if (conditions.days_before_gte !== undefined) parts.push(`${conditions.days_before_gte} días o más antes`);
  if (conditions.days_before_lte !== undefined) parts.push(`hasta ${conditions.days_before_lte} días antes`);
  if (Array.isArray(conditions.weekdays)) parts.push(conditions.weekdays.map((day) => days[Number(day)] ?? day).join(", "));
  if (basis === "temporada" && conditions.from && conditions.to) parts.push(`del ${monthDay(String(conditions.from))} al ${monthDay(String(conditions.to))}`);
  return parts.join(" · ") || "Sin condición";
}
