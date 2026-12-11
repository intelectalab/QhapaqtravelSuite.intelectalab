"use server";

import { revalidatePath } from "next/cache";
import type { RestoreResult, TrashParent, TrashRecord } from "@/lib/backups";
import { formValues, sendStep, type StepResult } from "@/lib/server/resource";
import { apiFetch } from "@/lib/server/api";

function refresh<T extends { done?: boolean; ok?: boolean }>(result: T): T {
  if (result.done || result.ok) revalidatePath("/admin/respaldos", "layout");
  return result;
}

export async function requestBackup(): Promise<StepResult> {
  return refresh(await sendStep("/admin/backups", "POST", {}, "No pudimos pedir el respaldo."));
}

export async function saveBackupSchedule(_state: StepResult, form: FormData): Promise<StepResult> {
  const body = formValues(form, ["frequency", "weekday", "monthday", "time"]);
  for (const key of ["weekday", "monthday"]) if (body[key] !== null && body[key] !== undefined) body[key] = Number(body[key]);
  return refresh(await sendStep("/admin/backups/schedule", "PUT", body, "No pudimos guardar la programación."));
}

export async function restoreRecord(table: string, id: string): Promise<RestoreResult> {
  const result = await apiFetch(`/admin/trash/${encodeURIComponent(table)}/${encodeURIComponent(id)}/restore`, { method: "POST", body: {} });
  if (result.ok) return refresh({ ok: true, message: null });
  const parent = (result.error?.details as { parent?: TrashParent } | null | undefined)?.parent;
  return { ok: false, message: result.error?.message ?? "No pudimos restaurar el registro.", ...(parent ? { parent } : {}) };
}

export async function viewTrashRecord(table: string, id: string): Promise<{ record: TrashRecord | null; message: string | null }> {
  const result = await apiFetch<TrashRecord>(`/admin/trash/${encodeURIComponent(table)}/${encodeURIComponent(id)}`);
  return result.ok && result.data ? { record: result.data, message: null } : { record: null, message: result.error?.message ?? "No pudimos abrir el registro." };
}
