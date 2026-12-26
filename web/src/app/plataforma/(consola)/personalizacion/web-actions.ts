"use server";

import { revalidatePath } from "next/cache";
import type { LandingEditState, LandingUploadResult } from "@/lib/landing-site";
import { apiFetch, type ApiResult } from "@/lib/server/api";

const BASE = "/platform/landing/site";

const LEGAL = "/platform/landing/legal";

const text = (form: FormData, name: string) => String(form.get(name) ?? "").trim();

const target = (form: FormData) => `${BASE}/pages/${encodeURIComponent(text(form, "page"))}`;

function parsed<T>(form: FormData, name: string, fallback: T): T {
  try {
    return JSON.parse(text(form, name)) as T;
  } catch {
    return fallback;
  }
}

function settle(result: ApiResult<unknown>, failure: string): LandingEditState {
  if (!result.ok) {
    const errors = Object.fromEntries(Object.entries(result.error?.errors ?? {}).map(([field, messages]) => [field, messages[0] ?? ""]));
    return { done: false, message: Object.values(errors)[0] ?? result.error?.message ?? failure, errors };
  }
  revalidatePath("/", "layout");
  return { done: true, message: null, errors: {} };
}

export async function saveLandingSection(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  const body = { values: parsed<Record<string, unknown>>(form, "values", {}), lock_version: Number(text(form, "lock_version")) };
  return settle(await apiFetch(`${target(form)}/sections/${encodeURIComponent(text(form, "section"))}`, { method: "PUT", body, realm: "platform" }), "No pudimos guardar la sección.");
}

export async function resetLandingSection(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  const body = { lock_version: Number(text(form, "lock_version")) };
  return settle(await apiFetch(`${target(form)}/sections/${encodeURIComponent(text(form, "section"))}/reset`, { method: "POST", body, realm: "platform" }), "No pudimos volver al contenido original.");
}

export async function saveLandingLayout(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  const body = { order: parsed<string[]>(form, "order", []), hidden: parsed<string[]>(form, "hidden", []), lock_version: Number(text(form, "lock_version")) };
  return settle(await apiFetch(`${target(form)}/layout`, { method: "PUT", body, realm: "platform" }), "No pudimos guardar el orden de las secciones.");
}

export async function uploadLandingPhoto(form: FormData): Promise<LandingUploadResult> {
  const result = await apiFetch<{ key: string }>(`${BASE}/photos`, { method: "POST", form, realm: "platform" });
  const state = settle(result, "No pudimos subir la foto.");
  return state.done && result.data ? { key: result.data.key } : { error: state.message ?? "No pudimos subir la foto." };
}

export async function addLandingPhoto(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  return settle(await apiFetch(`${BASE}/photos`, { method: "POST", form, realm: "platform" }), "No pudimos subir la foto.");
}

export async function saveLandingPhoto(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  const key = text(form, "key");
  const file = form.get("file");
  form.delete("key");
  if (!(file instanceof File) || file.size === 0) form.delete("file");
  return settle(await apiFetch(`${BASE}/photos/${encodeURIComponent(key)}`, { method: "POST", form, realm: "platform" }), "No pudimos guardar la foto.");
}

export async function removeLandingPhoto(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  return settle(await apiFetch(`${BASE}/photos/${encodeURIComponent(text(form, "key"))}`, { method: "DELETE", realm: "platform" }), "No pudimos quitar la foto.");
}

const legalTarget = (form: FormData) => `${LEGAL}/${encodeURIComponent(text(form, "document"))}`;

export async function saveLegalDraft(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  const body = { title: text(form, "title"), summary: text(form, "summary"), sections: parsed<unknown[]>(form, "sections", []), provisional: form.get("provisional") === "on", lock_version: Number(text(form, "lock_version")) };
  return settle(await apiFetch(`${legalTarget(form)}/draft`, { method: "PUT", body, realm: "platform" }), "No pudimos guardar el borrador.");
}

export async function discardLegalDraft(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  return settle(await apiFetch(`${legalTarget(form)}/draft`, { method: "DELETE", body: { lock_version: Number(text(form, "lock_version")) }, realm: "platform" }), "No pudimos descartar el borrador.");
}

export async function publishLegal(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  const body = { version: text(form, "version"), kind: text(form, "kind"), effective_on: text(form, "effective_on") || null, note: text(form, "note"), lock_version: Number(text(form, "lock_version")) };
  return settle(await apiFetch(`${legalTarget(form)}/publish`, { method: "POST", body, realm: "platform" }), "No pudimos publicar la versión.");
}

export async function withdrawLegal(_state: LandingEditState, form: FormData): Promise<LandingEditState> {
  return settle(await apiFetch(`${legalTarget(form)}/versions/${encodeURIComponent(text(form, "version"))}/withdraw`, { method: "POST", body: { reason: text(form, "reason") }, realm: "platform" }), "No pudimos retirar la versión.");
}
