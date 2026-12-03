"use server";

import { revalidatePath } from "next/cache";
import type { CarouselPhoto } from "@/lib/carousel";
import { apiFetch } from "@/lib/server/api";

export interface CarouselResult {
  ok: boolean;
  message: string | null;
  photo?: CarouselPhoto;
}

function failure(error: { message?: string; errors?: Record<string, string[]> } | null | undefined, fallback: string): CarouselResult {
  const first = error?.errors ? Object.values(error.errors)[0]?.[0] : undefined;
  return { ok: false, message: first ?? error?.message ?? fallback };
}

function refresh() {
  revalidatePath("/catalogo/productos", "layout");
  revalidatePath("/catalogo/carruseles", "layout");
}

const path = (code: string, id?: string) => `/catalog/products/${encodeURIComponent(code)}/media${id ? `/${encodeURIComponent(id)}` : ""}`;

export async function uploadCarouselPhoto(form: FormData): Promise<CarouselResult> {
  const code = String(form.get("code") ?? "");
  const body = new FormData();
  for (const key of ["file", "alt_text", "is_visible"]) {
    const value = form.get(key);
    if (value !== null) body.set(key, value);
  }
  const result = await apiFetch<CarouselPhoto>(path(code), { method: "POST", form: body });
  if (!result.ok || !result.data) return failure(result.error, "No pudimos subir la foto.");
  refresh();
  return { ok: true, message: null, photo: result.data };
}

export async function updateCarouselPhoto(code: string, id: string, changes: Partial<Pick<CarouselPhoto, "alt_text" | "is_main" | "is_visible" | "sort_order">>): Promise<CarouselResult> {
  const result = await apiFetch<CarouselPhoto>(path(code, id), { method: "PATCH", body: changes });
  if (!result.ok || !result.data) return failure(result.error, "No pudimos guardar el cambio.");
  refresh();
  return { ok: true, message: null, photo: result.data };
}

export async function removeCarouselPhoto(code: string, id: string): Promise<CarouselResult> {
  const result = await apiFetch(path(code, id), { method: "DELETE" });
  if (!result.ok) return failure(result.error, "No pudimos quitar la foto.");
  refresh();
  return { ok: true, message: null };
}
