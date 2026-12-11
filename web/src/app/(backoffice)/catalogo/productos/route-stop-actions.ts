"use server";

import { revalidatePath } from "next/cache";
import { sendStep, type StepResult } from "@/lib/server/resource";

const text = (form: FormData, field: string): string | null => {
  const raw = form.get(field);
  return typeof raw === "string" && raw.trim() !== "" ? raw.trim() : null;
};

const coordinate = (form: FormData, field: string): number | string | null => {
  const raw = text(form, field);
  if (raw === null) return null;
  const parsed = Number(raw.replace(",", "."));
  return Number.isFinite(parsed) ? parsed : raw;
};

const path = (form: FormData) => `/catalog/products/${encodeURIComponent(String(form.get("product") ?? ""))}/route-stops`;

const lockVersion = (form: FormData) => {
  const raw = text(form, "lock_version");
  return raw === null ? null : Number(raw);
};

async function run(target: string, method: "POST" | "PATCH" | "DELETE", body: Record<string, unknown>, failure: string): Promise<StepResult> {
  const result = await sendStep(target, method, body, failure);
  if (result.done) revalidatePath("/catalogo/productos", "layout");
  return result;
}

export async function saveRouteStop(_state: StepResult, form: FormData): Promise<StepResult> {
  const stop = text(form, "stop");
  const body = { lock_version: lockVersion(form), name: text(form, "name"), lat: coordinate(form, "lat"), lng: coordinate(form, "lng") };
  return stop ? run(`${path(form)}/${encodeURIComponent(stop)}`, "PATCH", body, "No pudimos guardar la parada.") : run(path(form), "POST", body, "No pudimos agregar la parada.");
}

export async function deleteRouteStop(_state: StepResult, form: FormData): Promise<StepResult> {
  return run(`${path(form)}/${encodeURIComponent(String(form.get("stop") ?? ""))}`, "DELETE", { lock_version: lockVersion(form) }, "No pudimos quitar la parada.");
}

export async function reorderRouteStops(_state: StepResult, form: FormData): Promise<StepResult> {
  let ids: string[] = [];
  try {
    const parsed = JSON.parse(String(form.get("ids") ?? "[]"));
    ids = Array.isArray(parsed) ? parsed.map(String) : [];
  } catch {
    ids = [];
  }
  return run(`${path(form)}/reorder`, "POST", { lock_version: lockVersion(form), ids }, "No pudimos cambiar el orden de las paradas.");
}
