"use server";

import { revalidatePath } from "next/cache";
import { type ConsoleResult, platformSend } from "@/lib/server/platformConsole";

export async function saveShowcaseBilling(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const body = Object.fromEntries(["unmarked", "tax", "card", "without_account"].filter((key) => form.get(key) !== null).map((key) => [key, String(form.get(key))]));
  const result = await platformSend("/showcase/billing-policy", "PUT", body, "No pudimos guardar el cobro de la vitrina.", () => "Cobro de la vitrina actualizado.");
  if (result.done) revalidatePath("/plataforma/vitrina");
  return result;
}
