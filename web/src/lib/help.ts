import type { Schema } from "./api/types";
import type { Tone } from "./tone";

export type HelpOrigin = "kipucontrol" | "adaptado" | "propio";

export type HelpAudience = "agency" | "platform";

export type HelpStatus = "published" | "archived";

export interface HelpStep {
  title: string;
  text: string;
}

export interface HelpFaq {
  question: string;
  answer: string;
}

export interface HelpArticleSummary {
  slug: string;
  audience: HelpAudience;
  module: string;
  screen: string;
  title: string;
  summary: string;
  roles: string[];
  steps_count: number;
  faqs_count: number;
  status: HelpStatus;
  origin: HelpOrigin;
  origin_label: string;
  sort_order: number;
  updated_at: string;
  adaptations?: number;
}

export interface HelpHistoryEntry {
  code: number;
  action: string;
  before: string | null;
  after: string | null;
  actor: string | null;
  at: string;
}

export interface HelpOptions {
  modules: string[];
  platform_modules?: string[];
  screens: string[];
  roles: { value: string; label: string }[];
  audiences?: { value: HelpAudience; label: string }[];
}

export interface HelpArticle extends HelpArticleSummary {
  steps: HelpStep[];
  faqs: HelpFaq[];
  keywords: string[];
  lock_version: number;
  related: HelpArticleSummary[];
  has_original: boolean;
  can_manage: boolean;
  history: HelpHistoryEntry[];
  options: HelpOptions | null;
}

export interface HelpIndex {
  articles: HelpArticleSummary[];
  modules: { module: string; count: number }[];
  counts: Record<string, number>;
  can_manage: boolean;
  filters: { q: string; module: string; status: string; audience?: string };
  options: HelpOptions | null;
}

export interface HelpScreen {
  path: string;
  article: (HelpArticleSummary & { steps: HelpStep[]; faqs: HelpFaq[]; keywords: string[]; lock_version: number }) | null;
  more: HelpArticleSummary[];
  related: HelpArticleSummary[];
  can_manage: boolean;
  assistant?: HelpAssistantStatus;
}

export interface HelpAssistantStatus {
  enabled: boolean;
  daily_limit?: number;
  remaining_today?: number;
  balance?: number | null;
}

export interface HelpAnswer {
  answered: boolean;
  answer: string;
  sources: HelpArticleSummary[];
  message: string | null;
  support_path: string;
  remaining_today: number;
}

export const HELP_ASK_URL = "/ayuda/preguntar";

export interface HelpRealm {
  centerHref: string;
  screenUrl: string;
  articleUrl: string;
  signalUrl: string | null;
  platform: boolean;
}

export const AGENCY_HELP: HelpRealm = { centerHref: "/ayuda", screenUrl: "/ayuda/pantalla", articleUrl: "/ayuda/articulo", signalUrl: "/ayuda/senal", platform: false };

export const PLATFORM_HELP: HelpRealm = { centerHref: "/plataforma/ayuda", screenUrl: "/plataforma/ayuda/pantalla", articleUrl: "/plataforma/ayuda/articulo", signalUrl: null, platform: true };

export type HelpSignal = { kind: "panel"; path: string } | { kind: "article"; slug: string; seconds: number };

export interface FirstStep {
  key: string;
  title: string;
  hint: string;
  href: string;
  help: { slug: string; title: string } | null;
  done: boolean;
}

export interface FirstStepsList {
  steps: FirstStep[];
  done: number;
  total: number;
}

export interface HelpInsights {
  period: { days: number; since: string; options: number[] };
  role: string | null;
  roles: { value: string; label: string }[];
  quick_exit_seconds: number;
  totals: { panel: number; zero_search: number; resolved: number; article_open: number; article_quick_exit: number };
  screens: { path: string; title: string | null; hits: number }[];
  searches: { query: string; hits: number; last_day: string; roles: string[]; sources: string[] }[];
  articles: { slug: string; title: string | null; opens: number; quick: number; rate: number }[];
}

export function isHelpSignal(value: unknown): value is HelpSignal {
  if (value === null || typeof value !== "object") return false;
  const signal = value as Record<string, unknown>;
  if (signal.kind === "panel") return typeof signal.path === "string" && signal.path.startsWith("/") && signal.path.length <= 300;
  return signal.kind === "article" && typeof signal.slug === "string" && /^[a-z0-9-]{1,80}$/.test(signal.slug) && typeof signal.seconds === "number" && Number.isInteger(signal.seconds) && signal.seconds >= 0 && signal.seconds <= 86400;
}

export type ErrorHelp = Schema<"ErrorHelp">;

export type HelpFocus = { kind: "step" | "faq"; index: number };

export function helpRealmOf(audience: HelpAudience): HelpRealm {
  return audience === "platform" ? PLATFORM_HELP : AGENCY_HELP;
}

export function errorHelpOf(value: unknown): ErrorHelp | null {
  if (value === null || typeof value !== "object") return null;
  const help = value as Record<string, unknown>;
  if (typeof help.slug !== "string" || help.slug === "" || typeof help.title !== "string" || typeof help.label !== "string" || help.label === "") return null;
  const raw = help.section !== null && typeof help.section === "object" ? (help.section as Record<string, unknown>) : null;
  const kind: HelpFocus["kind"] | null = raw?.kind === "faq" ? "faq" : raw?.kind === "step" ? "step" : null;
  const section = raw && kind && typeof raw.index === "number" && Number.isInteger(raw.index) && raw.index >= 0 && typeof raw.title === "string" ? { kind, index: raw.index, title: raw.title } : null;
  return { slug: help.slug, title: help.title, audience: help.audience === "platform" ? "platform" : "agency", label: help.label, section };
}

export const ORIGIN_TONES: Record<HelpOrigin, Tone> = { kipucontrol: "info", adaptado: "violet", propio: "sun" };

export const HELP_ACTIONS: Record<string, string> = {
  crear: "Creó el artículo",
  editar: "Editó el artículo",
  adaptar: "Adaptó la versión de {producto}",
  archivar: "Archivó el artículo",
  reactivar: "Reactivó el artículo",
  restaurar_original: "Volvió a la versión de {producto}",
};

export function helpHref(realm: HelpRealm, slug: string, edit = false): string {
  return `${realm.centerHref}/${encodeURIComponent(slug)}${edit ? "?editar=1" : ""}`;
}

export function helpQuery(filters: { q?: string; module?: string; status?: string; audience?: string }): string {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(filters)) if (value) params.set(key, value);
  const query = params.toString();
  return query ? `?${query}` : "";
}

export function splitKeywords(raw: string): string[] {
  return raw
    .split(",")
    .map((word) => word.trim())
    .filter((word) => word.length > 0);
}

function parseList(raw: FormDataEntryValue | null): Record<string, string>[] {
  try {
    const parsed: unknown = JSON.parse(typeof raw === "string" ? raw : "[]");
    return Array.isArray(parsed) ? (parsed as Record<string, string>[]) : [];
  } catch {
    return [];
  }
}

export function helpPayload(form: FormData): Record<string, unknown> {
  const text = (name: string) => String(form.get(name) ?? "").trim();
  const payload: Record<string, unknown> = {
    title: text("title"),
    module: text("module"),
    screen: text("screen"),
    summary: text("summary"),
    steps: parseList(form.get("steps")),
    faqs: parseList(form.get("faqs")),
    keywords: splitKeywords(text("keywords")),
    roles: form.getAll("roles").map(String),
  };
  if (form.has("audience")) payload.audience = text("audience");
  if (form.has("lock_version")) payload.lock_version = Number(form.get("lock_version"));
  return payload;
}

export function lockOf(form: FormData): Record<string, unknown> {
  return { lock_version: Number(form.get("lock_version") ?? 0) };
}

export function groupByModule<T extends { module: string }>(items: T[], order: string[]): { module: string; items: T[] }[] {
  const groups = new Map<string, T[]>();
  for (const item of items) groups.set(item.module, [...(groups.get(item.module) ?? []), item]);
  const rank = (module: string) => (order.indexOf(module) === -1 ? Number.MAX_SAFE_INTEGER : order.indexOf(module));
  return [...groups.entries()].sort(([a], [b]) => rank(a) - rank(b)).map(([module, grouped]) => ({ module, items: grouped }));
}
