"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

export async function saveQuotaBrake(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const exempt = [...form.keys()].filter((key) => key.startsWith("exempt_") && form.get(key) === "on").map((key) => key.slice(7));
  const result = await apiFetch("/platform/settings/quota-brake", { method: "PUT", body: { exempt }, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? "No pudimos guardar el freno de avisos." };
  }
  revalidatePath("/plataforma/configuracion");
  return { done: true, message: null };
}
