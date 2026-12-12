"use server";

import { revalidatePath } from "next/cache";
import { formValues, sendStep, type StepResult } from "@/lib/server/resource";

const NUMBERS = ["attribution_days", "soft_bounce_limit", "cart_abandoned_minutes", "lock_version"];

export async function saveMeasurement(_state: StepResult, form: FormData): Promise<StepResult> {
  const body = formValues(form, ["own_tracking", "automated_opens", ...NUMBERS]);
  for (const key of NUMBERS) if (body[key] !== undefined && body[key] !== null && body[key] !== "") body[key] = Number(body[key]);
  const result = await sendStep("/marketing/measurement", "PUT", body, "No pudimos guardar la medición.");
  if (result.done) {
    revalidatePath("/marketing/campanas", "layout");
    revalidatePath("/marketing/recuperacion");
  }
  return result;
}

export async function unblockAddress(_state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`/marketing/email-blocks/${encodeURIComponent(String(form.get("id") ?? ""))}`, "DELETE", {}, "No pudimos desbloquear la dirección.");
  if (result.done) revalidatePath("/marketing/campanas", "layout");
  return result;
}
