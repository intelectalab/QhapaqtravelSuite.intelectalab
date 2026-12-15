import "server-only";
import { notFound, redirect } from "next/navigation";
import { cache } from "react";
import type { ErrorHelp } from "@/lib/help";
import { REALMS } from "@/lib/realms";
import { apiFetch } from "./api";
import { fetchPages } from "./pages";

export async function getResource<T>(path: string, failure: string): Promise<T | null> {
  const result = await apiFetch<T>(path);
  if (result.status === 401) redirect(REALMS.agency.logout);
  if (result.status === 403 && result.error?.code === "MFA_REQUIRED") redirect(REALMS.agency.mfaPage);
  if (result.status === 404) notFound();
  if (result.status === 403) return null;
  if (!result.ok || !result.data) throw new Error(result.error?.message ?? failure);
  return result.data;
}

export async function getCollection<T, M>(path: string, failure: string, limit = 5000): Promise<{ items: T[]; meta: M } | null> {
  const result = await fetchPages<T, M>(path, limit);
  if (result.status === 401) redirect(REALMS.agency.logout);
  if (result.status === 403 && result.error?.code === "MFA_REQUIRED") redirect(REALMS.agency.mfaPage);
  if (result.status === 403) return null;
  if (!result.ok || !result.data) throw new Error(result.error?.message ?? failure);
  return { items: result.data.data, meta: result.data.meta };
}

export interface StepResult {
  message: string | null;
  done: boolean;
  warning?: string | null;
  help?: ErrorHelp | null;
}

type StepPayload = { data?: { warning?: unknown; warnings?: unknown } | null; meta?: { warning?: unknown; warnings?: unknown } | null } | null;

function stepWarning(payload: StepPayload): string | null {
  const notes = [payload?.data?.warning, payload?.meta?.warning, ...[payload?.data?.warnings, payload?.meta?.warnings].flatMap((list) => (Array.isArray(list) ? list : []))];
  const text = notes.filter((note): note is string => typeof note === "string" && note.trim() !== "");
  return text.length > 0 ? Array.from(new Set(text)).join(" ") : null;
}

export async function sendStep(path: string, method: "POST" | "PATCH" | "PUT" | "DELETE", body: Record<string, unknown>, failure: string): Promise<StepResult> {
  const result = await apiFetch<StepPayload>(path, { method, body, raw: true });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? failure, done: false, help: firstError ? null : (result.error?.help ?? null) };
  }
  return { message: null, done: true, warning: stepWarning(result.data) };
}

export function formValues(form: FormData, fields: string[]): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  for (const field of fields) {
    const raw = form.get(field);
    if (typeof raw === "string") body[field] = raw.trim() === "" ? null : raw.trim();
  }
  return body;
}

export const getCachedResource = cache(getResource);
