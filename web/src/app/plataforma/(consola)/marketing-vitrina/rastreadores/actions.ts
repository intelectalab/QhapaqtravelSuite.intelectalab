"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

export async function saveCrawlerPolicy(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const result = await apiFetch("/platform/landing/crawlers", { method: "PUT", body: { allow_ai_training: form.get("allow_ai_training") === "on" }, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? "No pudimos guardar los rastreadores." };
  }
  revalidatePath("/plataforma/marketing-vitrina/rastreadores");
  return { done: true, message: null };
}
