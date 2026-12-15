"use server";

import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { apiFetch } from "@/lib/server/api";
import { formValues, sendStep, type StepResult } from "@/lib/server/resource";

const BASE = "/finanzas/liquidaciones-ota";
const MAX_BYTES = 4 * 1024 * 1024;

const text = (form: FormData, key: string) => String(form.get(key) ?? "").trim();

function refresh(result: StepResult): StepResult {
  if (result.done) revalidatePath(BASE, "layout");
  return result;
}

export async function importOtaSettlement(_state: StepResult, form: FormData): Promise<StepResult> {
  const file = form.get("file");
  if (!(file instanceof File) || file.size === 0) return { message: "Adjunta la liquidación en CSV, TXT o XLSX.", done: false };
  if (file.size > MAX_BYTES) return { message: "La liquidación supera los 4 MB. Divídela por periodos.", done: false };
  const payload = new FormData();
  for (const field of ["connection", "currency", "period_from", "period_to", "payout_ref", "payout_date", "declared_total"]) {
    const value = text(form, field);
    if (value !== "") payload.set(field, value);
  }
  payload.set("file", file, file.name);
  const result = await apiFetch<{ code: string }>("/finance/ota-settlements", { method: "POST", form: payload });
  if (!result.ok || !result.data) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "No pudimos importar la liquidación.", done: false };
  }
  revalidatePath(BASE, "layout");
  return { message: result.data.code, done: true };
}

export async function updateOtaSettlement(_state: StepResult, form: FormData): Promise<StepResult> {
  return refresh(await sendStep(`/finance/ota-settlements/${encodeURIComponent(text(form, "code"))}`, "PATCH", formValues(form, ["payout_ref", "payout_date", "declared_total"]), "No pudimos guardar la liquidación."));
}

export async function rematchOtaSettlement(_state: StepResult, form: FormData): Promise<StepResult> {
  return refresh(await sendStep(`/finance/ota-settlements/${encodeURIComponent(text(form, "code"))}/rematch`, "POST", {}, "No pudimos volver a cruzar la liquidación."));
}

export async function resolveOtaDifference(_state: StepResult, form: FormData): Promise<StepResult> {
  return refresh(await sendStep(`/finance/ota-settlement-lines/${encodeURIComponent(text(form, "id"))}/resolve`, "POST", { resolution: text(form, "resolution"), note: text(form, "note") }, "No pudimos cerrar la diferencia."));
}

export async function deleteOtaSettlement(_state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`/finance/ota-settlements/${encodeURIComponent(text(form, "code"))}`, "DELETE", {}, "No pudimos eliminar la liquidación.");
  if (!result.done) return result;
  revalidatePath(BASE, "layout");
  redirect(BASE);
}
