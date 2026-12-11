"use server";

import { revalidatePath } from "next/cache";
import type { ClientDataExport } from "@/lib/clients";
import { apiFetch } from "@/lib/server/api";

export interface ClientExportState {
  message: string | null;
  done: boolean;
}

export async function requestClientDataExport(_state: ClientExportState, form: FormData): Promise<ClientExportState> {
  const code = String(form.get("code") ?? "");
  const caseCode = String(form.get("case") ?? "").trim();
  const result = await apiFetch<ClientDataExport>(`/crm/clients/${encodeURIComponent(code)}/data-exports`, { method: "POST", body: { case: caseCode === "" ? null : caseCode } });
  if (!result.ok) return { done: false, message: result.error?.message ?? "No pudimos pedir el paquete de datos." };
  revalidatePath(`/crm/clientes/${code}`);
  return { done: true, message: null };
}

export async function clientDataExportLink(id: string): Promise<{ url: string | null; message: string | null }> {
  const result = await apiFetch<{ url: string }>(`/crm/data-exports/${encodeURIComponent(id)}/download`);
  return result.ok && result.data ? { url: result.data.url, message: null } : { url: null, message: result.error?.message ?? "No pudimos preparar la descarga." };
}
