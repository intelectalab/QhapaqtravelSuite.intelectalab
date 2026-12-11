"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/server/api";
import type { SiteLocale } from "@/lib/site-i18n";

export async function setPortalLocale(locale: SiteLocale): Promise<{ done: boolean; message: string | null }> {
  const result = await apiFetch<{ locale: string }>("/portal/client/locale", { method: "PUT", body: { locale } });
  if (!result.ok && result.error?.code !== "CFG-BR-01") {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? "No pudimos cambiar el idioma." };
  }
  revalidatePath("/portal", "layout");
  return { done: true, message: null };
}
