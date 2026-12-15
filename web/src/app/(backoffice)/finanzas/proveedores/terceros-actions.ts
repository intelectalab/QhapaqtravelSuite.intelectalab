"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/server/api";
import { sendStep, type StepResult } from "@/lib/server/resource";
import { reconciliationSummary } from "@/lib/third-party";

type Summary = { checked: number; conciliada: number; diferencia: number; sin_proveedor: number; errores: number };

export async function reconcileThirdParty(): Promise<{ ok: boolean; message: string }> {
  const result = await apiFetch<{ summary: Summary }>("/finance/third-party-bookings/reconcile", { method: "POST", body: {} });
  revalidatePath("/finanzas/proveedores/terceros");
  if (!result.ok || !result.data) return { ok: false, message: result.error?.message ?? "No pudimos conciliar con los proveedores." };
  return { ok: true, message: reconciliationSummary(result.data.summary) };
}

export async function acceptProviderAmount(_state: StepResult, form: FormData): Promise<StepResult> {
  const id = String(form.get("id") ?? "");
  const result = await sendStep(`/finance/third-party-bookings/${encodeURIComponent(id)}/accept-provider-amount`, "POST", {}, "No pudimos aceptar el monto del proveedor.");
  if (result.done) revalidatePath("/finanzas/proveedores", "layout");
  return result;
}
