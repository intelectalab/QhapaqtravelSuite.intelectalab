"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/server/api";
import { formValues, sendStep, type StepResult } from "@/lib/server/resource";

export interface AdvanceState extends StepResult {
  warnings?: string[];
  id?: string | null;
}

const LIST = "/operaciones/viaticos";

function refresh(id?: string) {
  revalidatePath(LIST);
  if (id) revalidatePath(`${LIST}/${id}`);
}

function failureOf(result: { error?: { message?: string; errors?: Record<string, string[]> } | null }, failure: string): string {
  const field = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
  return field ?? result.error?.message ?? failure;
}

export async function deliverAdvance(_state: AdvanceState, form: FormData): Promise<AdvanceState> {
  const body = formValues(form, ["guide_id", "order", "shared_departure", "service_date", "account", "currency", "amount", "expected_amount", "purpose", "note"]);
  body.acknowledge = form.get("acknowledge") === "on";
  const result = await apiFetch<{ data: { id: string } }>("/ops/cash-advances", { method: "POST", body, raw: true });
  if (!result.ok) {
    const warnings = result.error?.code === "OPS-BR-100" && Array.isArray(result.error.details?.warnings) ? result.error.details.warnings.filter((note): note is string => typeof note === "string") : [];
    return { message: warnings.length > 0 ? null : failureOf(result, "No pudimos entregar el viático."), done: false, warnings };
  }
  refresh();
  return { message: null, done: true, id: result.data?.data.id ?? null };
}

export async function updateAdvance(id: string, _state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`/ops/cash-advances/${encodeURIComponent(id)}`, "PATCH", formValues(form, ["purpose", "note", "expected_amount", "service_date"]), "No pudimos guardar el viático.");
  if (result.done) refresh(id);
  return result;
}

export async function addAdvanceExpense(id: string, _state: StepResult, form: FormData): Promise<StepResult> {
  const payload = new FormData();
  for (const field of ["category", "description", "amount", "spent_on", "receipt_type", "series_number", "supplier_name"]) {
    const value = form.get(field);
    if (typeof value === "string" && value.trim() !== "") payload.set(field, value.trim());
  }
  const file = form.get("file");
  if (file instanceof File && file.size > 0) payload.set("file", file, file.name);
  const result = await apiFetch(`/ops/cash-advances/${encodeURIComponent(id)}/expenses`, { method: "POST", form: payload });
  if (!result.ok) return { message: failureOf(result, "No pudimos registrar el gasto."), done: false };
  refresh(id);
  return { message: null, done: true };
}

export async function removeAdvanceExpense(id: string, expense: string, _state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`/ops/cash-advance-expenses/${encodeURIComponent(expense)}`, "DELETE", formValues(form, ["reason"]), "No pudimos retirar el gasto.");
  if (result.done) refresh(id);
  return result;
}

export async function settleAdvance(id: string, _state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`/ops/cash-advances/${encodeURIComponent(id)}/settle`, "POST", formValues(form, ["account", "note"]), "No pudimos cerrar la rendición.");
  if (result.done) refresh(id);
  return result;
}

export async function voidAdvance(id: string, _state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`/ops/cash-advances/${encodeURIComponent(id)}/void`, "POST", formValues(form, ["reason"]), "No pudimos anular el viático.");
  if (result.done) refresh(id);
  return result;
}
