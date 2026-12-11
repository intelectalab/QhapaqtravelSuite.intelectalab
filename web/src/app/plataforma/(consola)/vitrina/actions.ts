"use server";

import { revalidatePath } from "next/cache";
import { platformSend, type ConsoleResult } from "@/lib/server/platformConsole";

const text = (form: FormData, field: string) => String(form.get(field) ?? "").trim();

async function finish(result: Promise<ConsoleResult>): Promise<ConsoleResult> {
  const outcome = await result;
  if (outcome.done) revalidatePath("/plataforma/vitrina");
  return outcome;
}

export async function decideListing(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return finish(platformSend(`/showcase/listings/${encodeURIComponent(text(form, "code"))}/decision`, "POST", { decision: text(form, "decision"), reason: text(form, "reason") || null }, "No pudimos registrar la decisión."));
}

export async function moderateAgency(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return finish(platformSend(`/showcase/agencies/${encodeURIComponent(text(form, "code"))}/verify`, "POST", { action: text(form, "action") || "verificar", reason: text(form, "reason") || null }, "No pudimos actualizar la agencia."));
}
