"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

const PATH = "/plataforma/integraciones/otas";
const text = (form: FormData, field: string) => String(form.get(field) ?? "").trim();

function failure(error: { errors?: Record<string, string[]>; message?: string } | null | undefined, fallback: string): AdminActionState {
  const first = error?.errors ? Object.values(error.errors)[0]?.[0] : undefined;
  return { done: false, message: first ?? error?.message ?? fallback };
}

export async function saveOtaPlatform(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const ota = text(form, "ota");
  const secrets: Record<string, string> = {};
  for (const [key, value] of form.entries()) {
    if (key.startsWith("secret_") && typeof value === "string" && value.trim() !== "") secrets[key.slice(7)] = value.trim();
  }
  const result = await apiFetch(`/platform/integrations/ota/${encodeURIComponent(ota)}`, { method: "PUT", body: { enabled: form.get("enabled") === "on", mode: text(form, "mode"), secrets }, realm: "platform" });
  if (!result.ok) return failure(result.error, "No pudimos guardar la conexión con la OTA.");
  revalidatePath(PATH);
  return { done: true, message: null };
}

export async function testOtaPlatform(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const result = await apiFetch<{ test: { ok: boolean; message: string } }>(`/platform/integrations/ota/${encodeURIComponent(text(form, "ota"))}/test`, { method: "POST", body: {}, realm: "platform" });
  if (!result.ok || !result.data) return failure(result.error, "No pudimos probar la conexión.");
  revalidatePath(PATH);
  return result.data.test.ok ? { done: true, message: result.data.test.message } : { done: false, message: result.data.test.message };
}
