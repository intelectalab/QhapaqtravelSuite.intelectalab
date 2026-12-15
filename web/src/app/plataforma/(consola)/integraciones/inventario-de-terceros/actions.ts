"use server";

import { revalidatePath } from "next/cache";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

const PATH = "/plataforma/integraciones/inventario-de-terceros";

const text = (form: FormData, key: string) => String(form.get(key) ?? "").trim();

export async function saveTravelInventory(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const body: Record<string, unknown> = { provider: text(form, "provider"), environment: text(form, "environment"), offer_minutes: Number(text(form, "offer_minutes")) || null };
  for (const field of ["api_key", "secret"]) if (text(form, field) !== "") body[field] = text(form, field);
  const result = await apiFetch("/platform/integrations/travel-inventory", { method: "PUT", body, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? "No pudimos guardar la conexión con el proveedor de inventario." };
  }
  revalidatePath(PATH);
  return { done: true, message: null };
}

export async function testTravelInventory(): Promise<AdminActionState> {
  const result = await apiFetch<{ test: { ok: boolean; message: string } }>("/platform/integrations/travel-inventory/test", { method: "POST", body: {}, realm: "platform" });
  revalidatePath(PATH);
  if (!result.ok) return { done: false, message: result.error?.message ?? "No pudimos probar la conexión con el proveedor de inventario." };
  return result.data?.test.ok ? { done: true, message: null } : { done: false, message: result.data?.test.message ?? "El proveedor no reconoció las claves." };
}
