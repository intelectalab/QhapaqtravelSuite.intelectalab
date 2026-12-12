"use server";

import { productText } from "@/lib/server/brand";
import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

const text = (form: FormData, field: string) => String(form.get(field) ?? "").trim();

export async function saveLandingChat(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const body = {
    enabled: form.get("enabled") === "on",
    welcome: text(form, "welcome"),
    max_messages: Number(text(form, "max_messages")),
    per_ip_hour: Number(text(form, "per_ip_hour")),
    whatsapp: text(form, "whatsapp") || null,
    sales_email: text(form, "sales_email") || null,
    retention_days: Number(text(form, "retention_days")),
  };
  const result = await apiFetch("/platform/landing/chat", { method: "PUT", body, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? await productText("No pudimos guardar la configuración de {asistente}.") };
  }
  revalidatePath("/plataforma/marketing-vitrina/chatbot");
  return { done: true, message: null };
}
