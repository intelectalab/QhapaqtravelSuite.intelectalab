"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

export async function saveSiteDefaults(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const visible = [...form.keys()].filter((key) => key.startsWith("page_") && form.get(key) === "on").map((key) => key.slice(5));
  const result = await apiFetch("/platform/settings/site-defaults", { method: "PUT", body: { nav_visible: visible }, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? "No pudimos guardar las páginas de los sitios nuevos." };
  }
  revalidatePath("/plataforma/configuracion");
  return { done: true, message: null };
}
