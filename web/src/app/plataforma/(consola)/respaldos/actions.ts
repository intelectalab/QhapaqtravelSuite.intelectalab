"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/server/api";
import { platformSend, type ConsoleResult } from "@/lib/server/platformConsole";

const ROOT = "/plataforma/respaldos";

const text = (form: FormData, field: string) => String(form.get(field) ?? "").trim();

function refresh(result: ConsoleResult): ConsoleResult {
  if (result.done) revalidatePath(ROOT, "layout");
  return result;
}

export interface KeysResult extends ConsoleResult {
  privateKey: string | null;
  needsConfirm: boolean;
}

export async function runPlatformBackup(): Promise<ConsoleResult> {
  return refresh(await platformSend("/backups/run", "POST", {}, "No pudimos encolar la copia."));
}

export async function saveBackupDestination(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const type = text(form, "type");
  const fields: Record<string, string[]> = {
    sftp: ["host", "port", "username", "path", "private_key", "password"],
    s3: ["endpoint", "bucket", "region", "access_key", "secret_key", "prefix"],
    fake: ["label"],
  };
  const body: Record<string, unknown> = { type };
  for (const field of fields[type] ?? []) {
    const value = text(form, field);
    if (value === "" && ["private_key", "password", "secret_key"].includes(field)) continue;
    body[field] = field === "port" ? (value === "" ? null : Number(value)) : value === "" ? null : value;
  }
  return refresh(await platformSend("/backups/destination", "PUT", body, "No pudimos guardar el destino."));
}

export async function testBackupDestination(): Promise<ConsoleResult & { ok: boolean }> {
  const result = await apiFetch<{ test: { ok: boolean; message: string } }>("/platform/backups/destination/test", { method: "POST", body: {}, realm: "platform" });
  revalidatePath(ROOT, "layout");
  if (!result.ok || !result.data) return { done: false, ok: false, message: result.error?.message ?? "No pudimos probar la conexión." };
  return { done: true, ok: result.data.test.ok, message: result.data.test.message };
}

export async function generateBackupKeys(confirmReplace: boolean): Promise<KeysResult> {
  const result = await apiFetch<{ private_key: string }>("/platform/backups/keys", { method: "POST", body: { confirm_replace: confirmReplace }, realm: "platform" });
  if (!result.ok || !result.data) return { done: false, privateKey: null, needsConfirm: result.error?.code === "BACKUP_KEYS_EXIST", message: result.error?.message ?? "No pudimos generar las claves." };
  revalidatePath(ROOT, "layout");
  return { done: true, privateKey: result.data.private_key, needsConfirm: false, message: null };
}

export async function saveBackupRetention(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const body = Object.fromEntries(["daily_local", "daily_remote", "pitr_full_local", "pitr_full_remote"].map((field) => [field, Number(text(form, field))]));
  return refresh(await platformSend("/backups/retention", "PUT", body, "No pudimos guardar cuántas copias se guardan."));
}

export async function extractTenant(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const body: Record<string, unknown> = { tenant_id: text(form, "tenant_id"), reason: text(form, "reason") };
  if (text(form, "private_key") !== "") body.private_key = text(form, "private_key");
  return refresh(await platformSend(`/backups/${encodeURIComponent(text(form, "backup_id"))}/extract`, "POST", body, "No pudimos extraer la agencia."));
}

export async function startRestoreTest(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const body: Record<string, unknown> = {};
  if (text(form, "backup_id") !== "") body.backup_id = text(form, "backup_id");
  if (text(form, "private_key") !== "") body.private_key = text(form, "private_key");
  return refresh(await platformSend("/backups/restore-tests", "POST", body, "No pudimos lanzar la prueba de restauración."));
}
