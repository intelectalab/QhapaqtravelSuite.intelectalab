import { NAV_GROUPS, type NavGroup } from "@/config/navigation";
import type { PlanMetric } from "@/lib/platform";

export type BillingCycle = "month" | "year";

export interface PublicPlan {
  code: string;
  name: string;
  rank: number;
  price_month: number;
  price_year: number;
  currency: string;
  trial_days: number;
  support_level: string | null;
  saving_year: number;
  saving_percent: number;
  modules: number;
  previous: string | null;
  highlights: string[];
  limits: Partial<Record<PlanMetric, number | null>>;
  agencies: number;
  rules_included: number;
  rules_total: number;
}

export interface PlanFeatureRow {
  key: string;
  label: string;
  kind: "module" | "limit";
  addon: string | null;
  values: Record<string, string | null>;
}

export interface PlanFeatureGroup {
  group: string;
  items: PlanFeatureRow[];
}

export type AddonStatus = "included" | "available" | "unavailable";

export interface PublicAddon {
  code: string;
  label: string;
  unit: string | null;
  quantity_allowed: boolean;
  plans: Record<string, { status: AddonStatus; price: number | null }>;
}

export interface PublicRule {
  code: string;
  group: string;
  name: string;
  description: string;
  from: string | null;
  rank: number;
}

export interface PlansCatalog {
  currency: string;
  plans: PublicPlan[];
  features: PlanFeatureGroup[];
  addons: PublicAddon[];
  rules: { group: string; rules: PublicRule[] }[];
}

export interface SoftwareOverview {
  agencies: { live: number; active: number; cities: number };
  segments: { type: string; agencies: number; plan: string | null; plan_name: string | null; plan_rank: number | null }[];
  funnel: Record<FunnelStep, number>;
  reservations: Record<string, number>;
  catalog: { products: number; rules: number; features: number; plans: number };
}

export type FunnelStep = "leads" | "opportunities" | "quotes" | "reservations" | "operations" | "payments";

export interface DemoOptions {
  business_types: string[];
  team_sizes: string[];
  plans: { code: string; name: string; trial_days: number }[];
}

export type DemoKind = "demo" | "trial";

export interface DemoFormState {
  message: string | null;
  done: boolean;
  code: string | null;
  errors: Record<string, string>;
  values: Record<string, string>;
}

export const DEMO_INITIAL: DemoFormState = { message: null, done: false, code: null, errors: {}, values: {} };

export const TRIAL_HREF = "/software/suscribirse?ciclo=prueba";

export const SITE_LINKS = [
  { key: "funciones", href: "/software/modulos" },
  { key: "planes", href: "/software/planes" },
  { key: "agencias", href: "/software/agencias" },
  { key: "blog", href: "/software/blog" },
  { key: "contacto", href: "/software/contacto" },
];

export interface ModuleArea {
  id: string;
  groups: NavGroup[];
}

const AREAS: { id: string; groups: string[] }[] = [
  { id: "vender", groups: ["crm", "marketing", "ventas"] },
  { id: "producto", groups: ["catalogo"] },
  { id: "operar", groups: ["operaciones", "movil"] },
  { id: "cobrar", groups: ["finanzas"] },
  { id: "distribuir", groups: ["canales"] },
  { id: "dirigir", groups: ["general", "inteligencia", "admin", "ayuda"] },
];

export const MODULE_AREAS: ModuleArea[] = AREAS.map((area) => ({
  ...area,
  groups: area.groups.map((id) => NAV_GROUPS.find((group) => group.id === id)).filter((group): group is NavGroup => group !== undefined),
}));

export function monthlyPrice(plan: Pick<PublicPlan, "price_month" | "price_year">, cycle: BillingCycle): number {
  return cycle === "year" ? plan.price_year / 12 : plan.price_month;
}

export function featuredPlan(plans: PublicPlan[]): PublicPlan | undefined {
  return [...plans].sort((a, b) => b.agencies - a.agencies || a.rank - b.rank)[0];
}

export function maxSaving(plans: PublicPlan[]): number {
  return plans.reduce((best, plan) => Math.max(best, plan.saving_percent), 0);
}

export function trialDays(plans: PublicPlan[]): number {
  return plans.reduce((best, plan) => Math.max(best, plan.trial_days), 0);
}

export function contactHref(kind: DemoKind, plan?: string, cycle?: BillingCycle): string {
  const params = new URLSearchParams({ tipo: kind === "trial" ? "prueba" : "demo" });
  if (plan) params.set("plan", plan);
  if (cycle) params.set("ciclo", cycle === "year" ? "anual" : "mensual");
  return `/software/contacto?${params.toString()}`;
}
