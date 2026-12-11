"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

async function send(path: string, body: Record<string, unknown>, revalidate: string, fallback: string): Promise<AdminActionState> {
  const result = await apiFetch(path, { method: "PUT", body, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? fallback };
  }
  revalidatePath(revalidate);
  return { done: true, message: null };
}

export async function saveMailSender(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  return send("/platform/settings/mail-sender", { mode: String(form.get("mode") ?? "") }, "/plataforma/integraciones/correo-de-salida", "No pudimos guardar el nombre del remitente.");
}

export async function saveLoginLockout(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  return send("/platform/settings/login-lockout", { attempts: Number(form.get("attempts")), minutes: Number(form.get("minutes")), notify: form.get("notify") === "on" }, "/plataforma/configuracion", "No pudimos guardar el bloqueo por intentos fallidos.");
}
