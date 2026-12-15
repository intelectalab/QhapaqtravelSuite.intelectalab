"use server";

import { revalidatePath } from "next/cache";
import type { OtaConversion } from "@/lib/growth";
import { apiFetch } from "@/lib/server/api";
import { formValues, sendStep, type StepResult } from "@/lib/server/resource";

export interface OtaConnectionResult extends StepResult {
  token?: string | null;
}

const text = (form: FormData, key: string) => String(form.get(key) ?? "").trim();

function refresh(result: StepResult): StepResult {
  if (result.done) revalidatePath("/canales/ota");
  return result;
}

async function sendConnection(path: string, method: "POST" | "PATCH", body: Record<string, unknown>, failure: string): Promise<OtaConnectionResult> {
  const result = await apiFetch<{ issued_token?: string }>(path, { method, body });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? failure, done: false, help: firstError ? null : (result.error?.help ?? null) };
  }
  revalidatePath("/canales/ota");
  return { message: null, done: true, token: result.data?.issued_token ?? null };
}

export async function saveOtaConnection(_state: OtaConnectionResult, form: FormData): Promise<OtaConnectionResult> {
  const code = text(form, "code");
  const body = { ...formValues(form, ["name", "account_ref", "commission_pct", "markup_pct", "settlement_tolerance", "client_id"]), sync_availability: text(form, "sync_availability") === "1" };
  if (text(form, "api_key") !== "") Object.assign(body, { api_key: text(form, "api_key") });
  if (code) return sendConnection(`/channels/ota/connections/${encodeURIComponent(code)}`, "PATCH", { ...body, lock_version: Number(text(form, "lock_version")) }, "No pudimos guardar la conexión.");
  return sendConnection("/channels/ota/connections", "POST", { ...body, ota: text(form, "ota") }, "No pudimos conectar la OTA.");
}

export async function regenerateOtaToken(_state: OtaConnectionResult, form: FormData): Promise<OtaConnectionResult> {
  return sendConnection(`/channels/ota/connections/${encodeURIComponent(text(form, "code"))}`, "PATCH", { action: "regenerar_token", lock_version: Number(text(form, "lock_version")) }, "No pudimos emitir un token nuevo.");
}

export async function otaConnectionStep(_state: StepResult, form: FormData): Promise<StepResult> {
  const code = encodeURIComponent(text(form, "code"));
  const step = text(form, "step");
  if (step === "sync") return refresh(await sendStep(`/channels/ota/connections/${code}/sync`, "POST", {}, "No pudimos sincronizar."));
  return refresh(await sendStep(`/channels/ota/connections/${code}`, "PATCH", { action: step, lock_version: Number(text(form, "lock_version")) }, "No pudimos cambiar el estado de la conexión."));
}

export async function convertOtaBooking(_state: StepResult, form: FormData): Promise<StepResult> {
  const id = encodeURIComponent(text(form, "id"));
  const client = text(form, "client_id");
  const result = await apiFetch<OtaConversion>(`/channels/ota/bookings/${id}/convert`, { method: "POST", body: client ? { client_id: client } : {} });
  if (!result.ok || !result.data) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "No pudimos convertir la reserva.", done: false };
  }
  revalidatePath("/canales/ota");
  if (result.data.status === "confirmada") return { message: result.data.reservation, done: true };
  return { message: result.data.error ?? `La reserva quedó ${result.data.status_label.toLowerCase()}.`, done: false };
}

export async function markCancelledInOta(_state: StepResult, form: FormData): Promise<StepResult> {
  return refresh(await sendStep(`/channels/ota/bookings/${encodeURIComponent(text(form, "id"))}/cancelled-in-ota`, "POST", {}, "No pudimos marcar la cancelación."));
}

export async function saveOtaMapping(_state: StepResult, form: FormData): Promise<StepResult> {
  const code = encodeURIComponent(text(form, "code"));
  const product = encodeURIComponent(text(form, "product"));
  if (!product) return { message: "Elige el producto del catálogo.", done: false };
  return refresh(
    await sendStep(
      `/channels/ota/connections/${code}/mappings/${product}`,
      "PUT",
      { ...formValues(form, ["ota_product_ref", "ota_option_ref", "price_mode", "fixed_price", "status", "allotment"]), stop_sale: text(form, "stop_sale") === "1" },
      "No pudimos guardar el mapeo.",
    ),
  );
}
