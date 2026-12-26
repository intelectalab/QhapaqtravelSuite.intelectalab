"use server";

import { revalidatePath } from "next/cache";
import type { SavedViewList, SavedViewsOverview } from "@/lib/saved-views";
import { apiFetch } from "./api";
import { sendStep, type StepResult } from "./resource";

const PATHS: Record<SavedViewList, string> = { leads: "/crm/leads", opportunities: "/crm/oportunidades", activities: "/crm/actividades" };

const isList = (value: unknown): value is SavedViewList => typeof value === "string" && value in PATHS;

const field = (form: FormData, key: string) => {
  const value = form.get(key);
  return typeof value === "string" && value.trim() !== "" ? value.trim() : undefined;
};

const parsed = (raw: string | undefined): unknown => {
  try {
    return raw ? JSON.parse(raw) : undefined;
  } catch {
    return undefined;
  }
};

function hiddenColumns(form: FormData): string[] {
  const all = parsed(field(form, "all_columns"));
  if (!Array.isArray(all)) return [];
  const visible = form.getAll("visible_columns").map(String);
  return all.filter((column): column is string => typeof column === "string" && !visible.includes(column));
}

export async function getSavedViews(list: SavedViewList): Promise<SavedViewsOverview | null> {
  const result = await apiFetch<SavedViewsOverview>(`/crm/saved-views?list=${list}`);
  return result.ok ? result.data : null;
}

export async function saveSavedView(_state: StepResult, form: FormData): Promise<StepResult> {
  const list = field(form, "list");
  if (!isList(list)) return { message: "Elige consultas, oportunidades o actividades.", done: false };
  const id = field(form, "id");
  const body = {
    name: field(form, "name"),
    scope: field(form, "scope") ?? "private",
    query: parsed(field(form, "query")) ?? {},
    hidden_columns: hiddenColumns(form),
  };
  const result = id
    ? await sendStep(`/crm/saved-views/${encodeURIComponent(id)}`, "PATCH", { ...body, lock_version: Number(field(form, "lock_version") ?? 0) }, "No pudimos guardar la vista.")
    : await sendStep("/crm/saved-views", "POST", { ...body, list, make_default: form.get("make_default") === "on" }, "No pudimos guardar la vista.");
  if (result.done) revalidatePath(PATHS[list]);
  return result;
}

export async function deleteSavedView(list: SavedViewList, id: string): Promise<StepResult> {
  const result = await sendStep(`/crm/saved-views/${encodeURIComponent(id)}`, "DELETE", {}, "No pudimos borrar la vista.");
  if (result.done && isList(list)) revalidatePath(PATHS[list]);
  return result;
}

export async function setDefaultSavedView(list: SavedViewList, key: string | null): Promise<StepResult> {
  const result = await sendStep("/crm/saved-views/default", "PUT", { list, view: key }, "No pudimos marcar la vista por defecto.");
  if (result.done && isList(list)) revalidatePath(PATHS[list]);
  return result;
}
