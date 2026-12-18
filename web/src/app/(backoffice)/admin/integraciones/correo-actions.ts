"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { sendAdmin, text } from "@/lib/server/admin";
import { apiFetch } from "@/lib/server/api";

const PATH = "/admin/integraciones";

export async function connectAgencyMail(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  if (text(form, "use") === "plataforma") {
    const chosen = await sendAdmin("/settings/outgoing-mail/use", "PUT", { use: "plataforma" }, PATH, "No pudimos cambiar el correo de salida.");
    if (chosen.done) revalidatePath("/dashboard");
    return { ...chosen, label: "plataforma" };
  }
  const provider = text(form, "provider");
  const result = await sendAdmin(
    "/settings/outgoing-mail",
    "PUT",
    {
      provider,
      address: text(form, "address"),
      password: text(form, "password") ?? null,
      from_name: text(form, "from_name") ?? null,
      test_to: text(form, "test_to") ?? null,
      ...(provider === "otro" ? { host: text(form, "host"), port: Number(text(form, "port") ?? 0), encryption: text(form, "encryption") } : {}),
    },
    PATH,
    "No pudimos conectar tu correo.",
  );
  if (result.done) revalidatePath("/dashboard");
  return { ...result, label: "propio" };
}

export async function connectAgencyInbox(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const port = text(form, "port");
  const days = text(form, "first_days");
  return sendAdmin("/settings/incoming-mail", "PUT", { folder: text(form, "folder") ?? null, first_days: days ? Number(days) : null, ...(form.has("host") ? { host: text(form, "host"), port: port ? Number(port) : null, encryption: text(form, "encryption") } : {}) }, PATH, "No pudimos conectar tu buzón.");
}

export async function disconnectAgencyInbox(): Promise<AdminActionState> {
  return sendAdmin("/settings/incoming-mail", "DELETE", {}, PATH, "No pudimos apagar la lectura del buzón.");
}

export async function syncAgencyInbox(): Promise<AdminActionState> {
  const result = await apiFetch<{ result: { received: number; duplicates: number; error?: string } }>("/settings/incoming-mail/sync", { method: "POST", body: {} });
  revalidatePath(PATH);
  if (!result.ok || !result.data) return { done: false, message: result.error?.message ?? "No pudimos revisar el buzón." };
  const outcome = result.data.result;
  if (outcome.error) return { done: false, message: outcome.error };
  return { done: true, message: outcome.received === 0 ? "Sin correos nuevos." : outcome.received === 1 ? "1 correo nuevo en la bandeja." : `${outcome.received} correos nuevos en la bandeja.` };
}

export async function disconnectAgencyMail(): Promise<AdminActionState> {
  const result = await sendAdmin("/settings/outgoing-mail", "DELETE", {}, PATH, "No pudimos desconectar tu correo.");
  if (result.done) revalidatePath("/dashboard");
  return result;
}
