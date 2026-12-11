"use server";

import { revalidatePath } from "next/cache";
import { type ConsoleResult, platformSend } from "@/lib/server/platformConsole";

export async function saveShowcaseBilling(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const result = await platformSend("/showcase/billing-policy", "PUT", { unmarked: String(form.get("unmarked") ?? "") }, "No pudimos guardar el cobro de la vitrina.", () => "Cobro de la vitrina actualizado.");
  if (result.done) revalidatePath("/plataforma/vitrina");
  return result;
}
