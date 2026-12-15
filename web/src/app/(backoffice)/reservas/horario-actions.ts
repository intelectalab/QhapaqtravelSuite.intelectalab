"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/server/api";
import { formValues, sendStep, type StepResult } from "@/lib/server/resource";

export async function ackReservationSchedule(code: string, keys: string[]): Promise<{ message: string | null }> {
  const result = await apiFetch(`/reservations/${encodeURIComponent(code)}/schedule/ack`, { method: "POST", body: { keys } });
  if (!result.ok) return { message: result.error?.message ?? "No pudimos marcar los avisos como revisados." };
  revalidatePath(`/reservas/${code}`);
  return { message: null };
}

export async function saveFlightTimes(code: string, _state: StepResult, form: FormData): Promise<StepResult> {
  const result = await sendStep(`/reservations/${encodeURIComponent(code)}/flight-times`, "PUT", formValues(form, ["arrival_time", "departure_time"]), "No pudimos guardar las horas de vuelo.");
  if (result.done) revalidatePath(`/reservas/${code}`);
  return result;
}
