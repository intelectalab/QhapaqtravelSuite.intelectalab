"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

const PATH = "/plataforma/integraciones/inteligencia-artificial";

const text = (form: FormData, key: string) => String(form.get(key) ?? "").trim();

export async function saveOpenAi(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const body: Record<string, unknown> = { text_model: text(form, "text_model"), image_model: text(form, "image_model"), price_in: text(form, "price_in"), price_out: text(form, "price_out") };
  if (text(form, "api_key") !== "") body.api_key = text(form, "api_key");
  const result = await apiFetch("/platform/integrations/openai", { method: "PUT", body, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? "No pudimos guardar la conexión con OpenAI." };
  }
  revalidatePath(PATH);
  return { done: true, message: null };
}

export async function testOpenAi(): Promise<AdminActionState> {
  const result = await apiFetch<{ test: { ok: boolean; message: string } }>("/platform/integrations/openai/test", { method: "POST", body: {}, realm: "platform" });
  revalidatePath(PATH);
  if (!result.ok) return { done: false, message: result.error?.message ?? "No pudimos probar la conexión con OpenAI." };
  return result.data?.test.ok ? { done: true, message: null } : { done: false, message: result.data?.test.message ?? "OpenAI no reconoció la clave." };
}
