"use server";

import { revalidatePath } from "next/cache";
import type { ConvertQuoteResponse } from "@/lib/api/types";
import type { ExternalOfferKind, ExternalOfferResult, ExternalOfferState } from "@/lib/external-offers";
import type { QuoteComparison, QuotePreview } from "@/lib/quotes";
import { apiFetch } from "@/lib/server/api";
import { stepByField, wizardFailure, type WizardResult } from "@/lib/wizard";

export interface QuotePayload {
  client_code: string;
  opportunity_code?: string;
  title: string;
  travel_from: string;
  travel_to: string;
  valid_until?: string;
  currency: string;
  pax_adt: number;
  pax_chd: number;
  pax_inf: number;
  discount_pct: number;
  tax_pct?: number;
  notes?: string;
  conditions?: string;
  arrival_time?: string | null;
  departure_time?: string | null;
  items: { product_code: string; date: string; service_time?: string | null; qty: number; pax: number; segment: string; rate_id?: string | null; unit_price?: number; unit_cost?: number }[];
  lock_version?: number;
}

export async function ackQuoteSchedule(code: string, keys: string[]): Promise<{ message: string | null }> {
  const result = await apiFetch(`/quotes/${encodeURIComponent(code)}/schedule/ack`, { method: "POST", body: { keys } });
  if (!result.ok) return { message: result.error?.message ?? "No pudimos marcar los avisos como revisados." };
  revalidatePath(`/cotizaciones/${code}`);
  return { message: null };
}

export async function previewQuote(payload: QuotePayload): Promise<{ preview: QuotePreview | null; message: string | null }> {
  const result = await apiFetch<QuotePreview>("/quotes/pricing/preview", { method: "POST", body: payload });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { preview: null, message: firstError ?? result.error?.message ?? null };
  }
  return { preview: result.data ?? null, message: null };
}

const quoteStepOf = stepByField({ client_code: 1, opportunity_code: 1, title: 1, valid_until: 1, currency: 1, travel_from: 2, travel_to: 2, pax_adt: 2, pax_chd: 2, pax_inf: 2, items: 3, discount_pct: 4, tax_pct: 4, notes: 4, conditions: 4 }, 1);

export async function checkQuoteStep(payload: QuotePayload, step: number): Promise<WizardResult<QuotePreview>> {
  const result = await apiFetch<QuotePreview>("/quotes/pricing/preview", { method: "POST", body: { ...payload, step } });
  return result.ok && result.data ? { ok: true, data: result.data } : wizardFailure(result, "No pudimos revisar este paso.", quoteStepOf);
}

export async function saveQuote(code: string | null, payload: QuotePayload, version?: number): Promise<WizardResult<{ code: string }>> {
  const path = code ? `/quotes/${encodeURIComponent(code)}/versions/${version ?? 1}` : "/quotes";
  const result = await apiFetch<{ code: string }>(path, { method: code ? "PUT" : "POST", body: payload });
  if (!result.ok || !result.data) return wizardFailure(result, "No pudimos guardar la cotización.", quoteStepOf);
  revalidatePath("/cotizaciones", "layout");
  revalidatePath("/crm/oportunidades", "layout");
  return { ok: true, data: { code: result.data.code ?? code ?? "" } };
}

export interface QuoteStepState {
  message: string | null;
  done: boolean;
}

const STEPS: Record<string, { path: string; method: "POST" | "DELETE"; fields: string[]; flags?: string[]; lists?: string[] }> = {
  send: { path: "send", method: "POST", fields: ["recipient", "phone", "message"], lists: ["channels"] },
  token: { path: "token", method: "POST", fields: [] },
  negotiate: { path: "negotiations", method: "POST", fields: ["channel", "note"], flags: ["new_version"] },
  view: { path: "views", method: "POST", fields: ["note"] },
  version: { path: "versions", method: "POST", fields: [] },
  request: { path: "internal-approval-requests", method: "POST", fields: ["note"] },
  decide: { path: "versions/{version}/internal-approval", method: "POST", fields: ["decision", "note"] },
  approve: { path: "approve", method: "POST", fields: ["approved_by_name", "channel", "ref", "internal_note"], flags: ["internal_approval"] },
  reject: { path: "reject", method: "POST", fields: ["reason"] },
  delete: { path: "", method: "DELETE", fields: ["reason"] },
};

export async function quoteStep(_state: QuoteStepState, form: FormData): Promise<QuoteStepState> {
  const code = String(form.get("code") ?? "");
  const step = STEPS[String(form.get("step") ?? "")];
  if (!step || !code) return { message: "Acción no disponible.", done: false };
  const body: Record<string, unknown> = {};
  for (const field of step.fields) {
    const raw = form.get(field);
    if (typeof raw === "string" && raw.trim() !== "") body[field] = raw.trim();
  }
  for (const list of step.lists ?? []) {
    body[list] = form.getAll(list).filter((value): value is string => typeof value === "string" && value !== "");
  }
  for (const flag of step.flags ?? []) {
    const raw = form.get(flag);
    body[flag] = raw === "1" || raw === "on" || raw === "true";
  }
  const lock = Number(form.get("lock_version"));
  if (form.has("lock_version") && Number.isInteger(lock)) body.lock_version = lock;
  const stepPath = step.path.replace("{version}", encodeURIComponent(String(form.get("version") ?? "")));
  const result = await apiFetch(`/quotes/${encodeURIComponent(code)}${stepPath ? `/${stepPath}` : ""}`, { method: step.method, body });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "No pudimos completar la acción.", done: false };
  }
  revalidatePath("/cotizaciones", "layout");
  revalidatePath("/crm/oportunidades", "layout");
  revalidatePath("/dashboard");
  return { message: null, done: true };
}

export interface ConvertState {
  message: string | null;
  done: boolean;
  reservation?: string;
  version?: number;
  edit?: boolean;
}

export async function createAlternativeVersion(_state: ConvertState, form: FormData): Promise<ConvertState> {
  const code = String(form.get("code") ?? "");
  const dates = [...form.entries()]
    .filter(([key, value]) => key.startsWith("date_") && typeof value === "string" && value !== "")
    .map(([key, value]) => ({ line: Number(key.slice(5)), date: String(value) }));
  if (dates.length < Number(form.get("required_dates") ?? 0)) return { message: "Elige una salida alternativa para cada ítem bloqueado.", done: false };
  const lock = Number(form.get("lock_version"));
  const body = { ...(dates.length > 0 ? { dates } : {}), ...(Number.isInteger(lock) ? { lock_version: lock } : {}) };
  const result = await apiFetch<{ code: string; version?: number }>(`/quotes/${encodeURIComponent(code)}/versions`, { method: "POST", body });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "No pudimos crear la nueva versión.", done: false };
  }
  revalidatePath("/cotizaciones", "layout");
  revalidatePath("/crm/oportunidades", "layout");
  return { message: null, done: true, version: result.data?.version, edit: dates.length === 0 || form.get("edit") === "1" };
}

export async function convertQuote(_state: ConvertState, form: FormData): Promise<ConvertState> {
  const code = String(form.get("code") ?? "");
  const notes = String(form.get("notes") ?? "").trim();
  const lock = Number(form.get("lock_version"));
  const result = await apiFetch<NonNullable<ConvertQuoteResponse["data"]>>(`/quotes/${encodeURIComponent(code)}/convert`, {
    method: "POST",
    body: { notes: notes || undefined, lock_version: Number.isFinite(lock) ? lock : undefined },
    headers: { "Idempotency-Key": String(form.get("idempotency_key") ?? "") },
  });
  if (!result.ok || !result.data) {
    return { message: result.error?.message ?? "No pudimos crear la reserva.", done: false };
  }
  revalidatePath("/cotizaciones", "layout");
  revalidatePath("/reservas", "layout");
  revalidatePath("/crm/oportunidades", "layout");
  revalidatePath("/dashboard");
  return { message: null, done: true, reservation: result.data.code };
}

export interface QuoteDuplicateState {
  message: string | null;
  done: boolean;
  code?: string;
}

export async function duplicateQuote(_state: QuoteDuplicateState, form: FormData): Promise<QuoteDuplicateState> {
  const code = String(form.get("code") ?? "");
  const note = String(form.get("note") ?? "").trim();
  const result = await apiFetch<{ code: string }>(`/quotes/${encodeURIComponent(code)}/duplicate`, { method: "POST", body: { note: note || undefined } });
  if (!result.ok || !result.data) return { message: result.error?.message ?? "No pudimos duplicar la cotización.", done: false };
  revalidatePath("/cotizaciones", "layout");
  return { message: null, done: true, code: result.data.code };
}

export async function reassignQuote(_state: QuoteStepState, form: FormData): Promise<QuoteStepState> {
  const code = String(form.get("code") ?? "");
  const lock = Number(form.get("lock_version"));
  const result = await apiFetch(`/quotes/${encodeURIComponent(code)}/reassign`, {
    method: "POST",
    body: { owner_id: String(form.get("owner_id") ?? ""), note: String(form.get("note") ?? "").trim() || undefined, lock_version: Number.isInteger(lock) ? lock : undefined },
  });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "No pudimos reasignar la cotización.", done: false };
  }
  revalidatePath("/cotizaciones", "layout");
  return { message: null, done: true };
}

export async function compareVersions(code: string, a: number, b: number): Promise<{ comparison: QuoteComparison | null; message: string | null }> {
  const result = await apiFetch<QuoteComparison>(`/quotes/${encodeURIComponent(code)}/versions/compare?a=${a}&b=${b}`);
  return result.ok && result.data ? { comparison: result.data, message: null } : { comparison: null, message: result.error?.message ?? "No pudimos comparar las versiones." };
}

export interface ExternalOfferSearch {
  kind: ExternalOfferKind;
  origin?: string;
  destination: string;
  date_from?: string;
  date_to?: string;
  pax?: number;
  rooms?: number;
}

function firstMessage(error: { message?: string; errors?: Record<string, string[]> } | null | undefined, fallback: string): string {
  const field = error?.errors ? Object.values(error.errors)[0]?.[0] : undefined;
  return field ?? error?.message ?? fallback;
}

export async function searchExternalOffers(code: string, criteria: ExternalOfferSearch): Promise<{ results: ExternalOfferResult[]; message: string | null }> {
  const body = Object.fromEntries(Object.entries(criteria).filter(([, value]) => value !== undefined && value !== ""));
  const result = await apiFetch<ExternalOfferState>(`/quotes/${encodeURIComponent(code)}/external-offers/search`, { method: "POST", body });
  if (!result.ok || !result.data) return { results: [], message: firstMessage(result.error, "No pudimos buscar ofertas en el proveedor.") };
  return { results: result.data.results ?? [], message: null };
}

export async function changeExternalOffer(code: string, change: { op: "add"; provider: string; offer_ref: string; key: string; markup_pct?: number } | { op: "hold" | "remove"; id: string }): Promise<{ state: ExternalOfferState | null; message: string | null }> {
  const base = `/quotes/${encodeURIComponent(code)}/external-offers`;
  const result =
    change.op === "add"
      ? await apiFetch<ExternalOfferState>(base, { method: "POST", body: { provider: change.provider, offer_ref: change.offer_ref, ...(change.markup_pct !== undefined ? { markup_pct: change.markup_pct } : {}) }, headers: { "Idempotency-Key": change.key } })
      : change.op === "hold"
        ? await apiFetch<ExternalOfferState>(`${base}/${encodeURIComponent(change.id)}/hold`, { method: "POST" })
        : await apiFetch<ExternalOfferState>(`${base}/${encodeURIComponent(change.id)}`, { method: "DELETE" });
  if (!result.ok) return { state: null, message: firstMessage(result.error, "No pudimos actualizar la oferta.") };
  revalidatePath(`/cotizaciones/${code}`);
  if (change.op === "remove") {
    const fresh = await apiFetch<ExternalOfferState>(base);
    return { state: fresh.ok ? fresh.data : null, message: null };
  }
  return { state: result.data, message: null };
}
