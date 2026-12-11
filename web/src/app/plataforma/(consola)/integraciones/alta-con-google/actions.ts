"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

const text = (form: FormData, field: string) => String(form.get(field) ?? "").trim();

export async function saveGoogleSignup(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const body = { enabled: form.get("enabled") === "on", client_id: text(form, "client_id") || null, client_secret: text(form, "client_secret") || null };
  const result = await apiFetch("/platform/integrations/google-signup", { method: "PUT", body, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? "No pudimos guardar el alta con Google." };
  }
  revalidatePath("/plataforma/integraciones/alta-con-google");
  return { done: true, message: null };
}
