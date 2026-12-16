"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { assistantReturnPath } from "@/lib/assistant";
import type { AiRequest } from "@/lib/growth";
import { apiFetch } from "@/lib/server/api";
import { formValues, sendStep, type StepResult } from "@/lib/server/resource";

const text = (form: FormData, key: string) => String(form.get(key) ?? "").trim();

const refresh = (form: FormData) => {
  revalidatePath("/", "layout");
  const back = assistantReturnPath(form.get("return_path"));
  if (back && back !== "/asistente") revalidatePath(back);
};

export interface AssistantState extends StepResult {
  request: AiRequest | null;
}

export async function askAssistant(_state: AssistantState, form: FormData): Promise<AssistantState> {
  const body = formValues(form, ["kind", "prompt", "source_type", "source_code"]);
  if (!body.source_code) {
    body.source_type = null;
    body.source_code = null;
  }
  const result = await apiFetch<AiRequest>("/ai/requests", { method: "POST", body });
  if (!result.ok || !result.data) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "El asistente no pudo responder.", done: false, request: null };
  }
  refresh(form);
  return { message: null, done: true, request: result.data };
}

export async function assistantRequest(id: string): Promise<AiRequest | null> {
  const result = await apiFetch<AiRequest>(`/ai/requests/${encodeURIComponent(id)}`);
  if (!result.ok || !result.data) return null;
  if (result.data.status !== "pending") revalidatePath("/", "layout");
  return result.data;
}

export async function assistantStep(_state: StepResult, form: FormData): Promise<StepResult> {
  const id = encodeURIComponent(text(form, "id"));
  const step = text(form, "step") === "discard" ? "discard" : "apply";
  const body = step === "apply" ? { confirm: text(form, "confirm") === "1", void_approval: text(form, "void_approval") === "1" } : {};
  const result = await sendStep(`/ai/requests/${id}/${step}`, "POST", body, step === "apply" ? "No pudimos aplicar el borrador." : "No pudimos descartar el borrador.");
  if (result.done) refresh(form);
  return result;
}

export interface AssistantQuoteClient {
  code: string;
  name: string;
  country: string | null;
}

export async function assistantQuoteClients(): Promise<AssistantQuoteClient[] | null> {
  const result = await apiFetch<{ clients: AssistantQuoteClient[] }>("/quotes/form-options");
  return result.ok && result.data ? result.data.clients.map((client) => ({ code: client.code, name: client.name, country: client.country })) : null;
}

export interface AssistantQuoteLine {
  product_code: string;
  date: string;
  pax: number;
}

export interface AssistantQuoteSkipped {
  product_code: string;
  name: string;
  date: string;
  reason: string;
}

export interface AssistantQuotePlan {
  lines: AssistantQuoteLine[];
  skipped: AssistantQuoteSkipped[];
  pricing: { lines: { total: string; margin_pct: string | null }[]; totals: { grand_total: string; margin_pct: string | null; per_pax: string | null } } | null;
}

export interface AssistantQuoteState {
  message: string | null;
  plan: AssistantQuotePlan | null;
  skipped: AssistantQuoteSkipped[];
  currency: string;
}

const quoteBody = (form: FormData) => ({ ...formValues(form, ["client_code", "travel_from", "currency", "title"]), pax: Number(text(form, "pax")) || null });

export async function assistantQuote(_state: AssistantQuoteState, form: FormData): Promise<AssistantQuoteState> {
  const id = encodeURIComponent(text(form, "id"));
  const body = quoteBody(form);
  const currency = text(form, "currency") || "PEN";
  const create = text(form, "step") === "create";
  const result = await apiFetch<AssistantQuotePlan & { quote?: string }>(`/ai/requests/${id}/quote${create ? "" : "/preview"}`, { method: "POST", body });
  if (!result.ok || !result.data) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    const details = (result.error as { details?: { skipped?: AssistantQuoteSkipped[] } } | undefined)?.details;
    return { message: firstError ?? result.error?.message ?? "No pudimos armar la cotización.", plan: null, skipped: details?.skipped ?? [], currency };
  }
  if (create && result.data.quote) {
    refresh(form);
    redirect(`/cotizaciones/${encodeURIComponent(result.data.quote)}`);
  }
  return { message: null, plan: result.data, skipped: result.data.skipped, currency };
}

export interface PackPurchaseState {
  message: string | null;
  done: boolean;
}

export async function buyAssistantPack(): Promise<PackPurchaseState> {
  const result = await apiFetch("/ai/request-packs/purchase", { method: "POST", body: {} });
  if (!result.ok) return { done: false, message: result.status === 403 ? "El paquete lo compra quien administra la suscripción de la agencia." : (result.error?.message ?? "No pudimos comprar el paquete.") };
  revalidatePath("/", "layout");
  return { done: true, message: null };
}
