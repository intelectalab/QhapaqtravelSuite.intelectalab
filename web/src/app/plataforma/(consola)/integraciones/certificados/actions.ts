"use server";

import { revalidatePath } from "next/cache";
import { platformSend, type ConsoleResult } from "@/lib/server/platformConsole";

const PATH = "/plataforma/integraciones/certificados";
const text = (form: FormData, name: string) => String(form.get(name) ?? "").trim();

function done(outcome: ConsoleResult): ConsoleResult {
  if (outcome.done) revalidatePath(PATH);
  return outcome;
}

export async function saveCertificates(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const body = {
    lock_version: Number(text(form, "lock_version")),
    directory: text(form, "directory"),
    directory_url: text(form, "directory_url") || null,
    email: text(form, "email"),
    alert_days: Number(text(form, "alert_days")),
    wildcard_mode: text(form, "wildcard_mode"),
    wildcard_provider: text(form, "wildcard_provider") || null,
    wildcard_owner: text(form, "wildcard_owner") || null,
  };
  return done(await platformSend("/integrations/certificates", "PUT", body, "No pudimos guardar los ajustes de certificados."));
}

export async function testCertificates(): Promise<ConsoleResult> {
  const outcome = await platformSend<{ ok: boolean; message: string }>("/integrations/certificates/test", "POST", {}, "No pudimos probar el emisor.", (data) => data?.message ?? null);
  revalidatePath(PATH);
  return outcome;
}
