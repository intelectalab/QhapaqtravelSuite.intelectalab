import { CryptoDigestAlgorithm, digestStringAsync } from "expo-crypto";
import { api, ApiRequestError } from "../api/client";
import { getDb, getState, setState, type Db } from "../offline/db";
import { enqueue } from "../offline/outbox";
import type { Assignment } from "../types";
import { applyCheckin } from "./actions";
import type { ScanOutcome } from "./checkin";
import { updateAssignment } from "./repository";

export type PassStatus = "emitido" | "usado" | "anulado";

export interface ManifestPass {
  hash: string;
  passenger_id: string;
  name: string;
  status: PassStatus;
  scanned_at: string | null;
  waiver: "no_aplica" | "pendiente" | "falta_tutor" | "firmado";
}

export interface ScanManifest {
  date: string;
  enabled: boolean;
  requires_in_progress: boolean;
  generated_at: string;
  valid_until: string;
  services: { assignment_id: string; service_id: string; service_code: string; name: string; time: string | null; passes: ManifestPass[] }[];
}

export interface ManifestInfo {
  enabled: boolean;
  generated_at: string;
  valid_until: string;
  passes: number;
}

export interface LocalPass {
  hash: string;
  assignment_id: string;
  service_code: string;
  service_name: string;
  passenger_id: string;
  name: string;
  status: PassStatus;
  scanned_at: string | null;
  waiver: ManifestPass["waiver"];
  local: number;
}

const STATE_KEY = "scan_manifest";

function clock(value: string): string {
  const date = new Date(value);
  return `${String(date.getHours()).padStart(2, "0")}:${String(date.getMinutes()).padStart(2, "0")}`;
}

export function manifestStatus(info: ManifestInfo | null, now: number = Date.now()): "missing" | "disabled" | "stale" | "ready" {
  if (!info) return "missing";
  if (!info.enabled) return "disabled";
  if (now > Date.parse(info.valid_until)) return "stale";
  return "ready";
}

export function validateOffline(pass: LocalPass | null, serviceCode: string, info: ManifestInfo | null, now: number = Date.now()): ScanOutcome {
  const state = manifestStatus(info, now);
  if (state === "missing") return { tone: "warn", title: "Sin pases guardados", message: "Conéctate una vez hoy para guardar los pases de tus servicios, o marca al pasajero en la lista del servicio." };
  if (state === "disabled") return { tone: "warn", title: "Sin conexión", message: "Tu agencia valida los pases solo con conexión. Marca al pasajero en la lista del servicio." };
  if (state === "stale") return { tone: "warn", title: "Pases desactualizados", message: "Los pases guardados son de otro día. Conéctate para descargar los de hoy o marca al pasajero en la lista." };
  if (!pass) return { tone: "bad", title: "Pase no reconocido", message: "Este QR no está entre los pases guardados de tus servicios de hoy." };
  if (pass.service_code !== serviceCode) return { tone: "bad", title: "No pertenece a este servicio", message: `El pase de ${pass.name} es para «${pass.service_name}».` };
  if (pass.status === "anulado") return { tone: "bad", title: "Pase anulado", message: "Este pase fue anulado. Pide al pasajero el pase vigente desde su portal." };
  if (pass.status === "usado") return { tone: "warn", title: "Ya registrado", message: pass.scanned_at ? `${pass.name} ya ingresó a las ${clock(pass.scanned_at)}. Un pase se usa una sola vez.` : `${pass.name} ya ingresó. Un pase se usa una sola vez.` };
  if (pass.waiver === "pendiente" || pass.waiver === "falta_tutor") return { tone: "warn", title: "Falta el deslinde", message: `${pass.name} no tiene el deslinde firmado. Pídele que lo firme desde su portal cuando haya señal.` };
  return { tone: "ok", title: "Ingreso registrado", message: `${pass.name} registró su ingreso sin conexión. Se envía a tu agencia al volver la señal.`, passengerId: pass.passenger_id };
}

export async function passHash(token: string): Promise<string> {
  return (await digestStringAsync(CryptoDigestAlgorithm.SHA256, token)).toLowerCase();
}

export async function manifestInfo(): Promise<ManifestInfo | null> {
  const value = await getState(STATE_KEY);
  return value ? (JSON.parse(value) as ManifestInfo) : null;
}

async function storeManifest(db: Db, manifest: ScanManifest): Promise<void> {
  const pending = new Set(
    (
      await db.getAllAsync<{ hash: string }>(
        `SELECT s.hash FROM scan_passes s WHERE s.local = 1 AND EXISTS (
           SELECT 1 FROM outbox o WHERE o.type = 'checkin_scan' AND o.state IN ('pending', 'syncing') AND o.coalesce_key = 'checkin_scan:' || s.assignment_id || ':' || s.passenger_id
         )`,
      )
    ).map((row) => row.hash),
  );
  await db.withTransactionAsync(async () => {
    await db.runAsync(`DELETE FROM scan_passes WHERE hash NOT IN (${[...pending].map(() => "?").join(",") || "''"})`, [...pending]);
    for (const service of manifest.services) {
      for (const pass of service.passes) {
        if (pending.has(pass.hash) && pass.status !== "usado") continue;
        await db.runAsync(
          `INSERT OR REPLACE INTO scan_passes (hash, assignment_id, service_code, service_name, passenger_id, name, status, scanned_at, waiver, local)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)`,
          [pass.hash, service.assignment_id, service.service_code, service.name, pass.passenger_id, pass.name, pass.status, pass.scanned_at, pass.waiver],
        );
      }
    }
  });
  const info: ManifestInfo = { enabled: manifest.enabled, generated_at: manifest.generated_at, valid_until: manifest.valid_until, passes: manifest.services.reduce((total, service) => total + service.passes.length, 0) };
  await setState(STATE_KEY, JSON.stringify(info));
}

export async function downloadScanManifest(): Promise<void> {
  const db = await getDb();
  try {
    const manifest = await api<ScanManifest>("/mobile/operator/scan-manifest");
    await storeManifest(db, manifest);
  } catch (error) {
    if (error instanceof ApiRequestError && error.detail.status === 403) {
      await db.runAsync("DELETE FROM scan_passes WHERE local = 0");
      await setState(STATE_KEY, JSON.stringify({ enabled: false, generated_at: new Date().toISOString(), valid_until: new Date().toISOString(), passes: 0 } satisfies ManifestInfo));
      return;
    }
    throw error;
  }
}

export async function scanOffline(assignment: Assignment, token: string, online = false): Promise<ScanOutcome> {
  const db = await getDb();
  const hash = await passHash(token);
  const pass = await db.getFirstAsync<LocalPass>("SELECT * FROM scan_passes WHERE hash = ?", [hash]);
  const outcome = validateOffline(pass, assignment.service.code, await manifestInfo());
  if (outcome.tone !== "ok" || !pass) return outcome;

  const at = new Date().toISOString();
  await enqueue("checkin_scan", assignment.id, { token, passenger_id: pass.passenger_id }, online, async (tx) => {
    await tx.runAsync("UPDATE scan_passes SET status = 'usado', scanned_at = ?, local = 1 WHERE hash = ?", [at, hash]);
    await updateAssignment(tx, assignment.id, (current) => applyCheckin(current, pass.passenger_id, at, false));
  });
  return outcome;
}
