import type { Tone } from "@/lib/tone";

export type PlatformBackupStatus = "procesando" | "ok" | "fallido";

export type RemoteStatus = "sin_destino" | "pendiente" | "subido" | "fallido";

export type BackupLocation = "ambos" | "servidor" | "externo" | "ninguno";

export type DestinationType = "none" | "sftp" | "s3" | "fake";

export interface BackupStep {
  step: string;
  ok: boolean;
  detail: string | null;
  seconds: number;
}

export interface RestoreDifference {
  table: string;
  issue: string;
  expected: number | null;
  found: number | null;
}

export interface RestoreResult {
  ok: boolean;
  tables_checked?: number;
  rows_checked?: number;
  rls_tables?: number;
  differences: RestoreDifference[];
  duration_s: number;
  decrypted: boolean;
}

export interface PlatformBackupItem {
  id: string;
  kind: string;
  kind_label: string;
  status: PlatformBackupStatus;
  started_at: string;
  finished_at: string | null;
  size_bytes: number | null;
  checksum: string | null;
  location: BackupLocation;
  remote_status: RemoteStatus;
  encrypted: boolean;
  tables: number | null;
  rows: number | null;
  files: number | null;
  steps: BackupStep[];
  remote_error: string | null;
  tenant: { id: string; name: string } | null;
  reason: string | null;
  source_id: string | null;
  result: RestoreResult | null;
  expires_at: string | null;
  error: string | null;
  requested_by: string | null;
}

export interface PitrState {
  available: boolean;
  last_archived_at: string | null;
  last_failed_at: string | null;
  last_failed_wal: string | null;
  recoverable_from: string | null;
  last_full_at: string | null;
  last_backup: { type: string | null; at: string | null; size_bytes: number } | null;
  last_run: Record<string, unknown> | null;
  backups: number;
  repos: { name: string; status: string; encrypted: boolean }[];
  stale: boolean;
  message: string | null;
  checked_at: string | null;
}

export interface BackupIssue {
  code: "diaria_vieja" | "pitr_detenida" | "sin_destino" | "sin_cifrado" | "prueba_vieja" | "subida_fallida";
  severity: "error" | "aviso";
  title: string;
  detail: string;
}

export interface BackupRetention {
  daily_local: number;
  daily_remote: number;
  pitr_full_local: number;
  pitr_full_remote: number;
}

export interface DestinationOverview {
  type: DestinationType;
  configured: boolean;
  options: Record<string, string | number | boolean | null>;
  verified_at: string | null;
  last_test: { ok: boolean; message: string; at: string } | null;
  retention: BackupRetention;
  keys: { configured: boolean; public_key: string | null; generated_at: string | null };
  pitr_remote: boolean;
  fake_allowed: boolean;
}

export interface PlatformBackupsOverview {
  items: PlatformBackupItem[];
  summary: {
    last_daily: PlatformBackupItem | null;
    last_ok: PlatformBackupItem | null;
    last_test: PlatformBackupItem | null;
    in_progress: boolean;
    destination: DestinationOverview;
    pitr: PitrState;
    issues: BackupIssue[];
  };
}

export interface ExtractionsOverview {
  items: PlatformBackupItem[];
  copies: PlatformBackupItem[];
  retention_days: number;
}

export interface RestoreTestsOverview {
  items: PlatformBackupItem[];
  last: PlatformBackupItem | null;
  next_automatic_at: string;
}

export interface CardState {
  tone: Tone;
  badge: string;
  problem: string | null;
}

export const DESTINATION_LABEL: Record<DestinationType, string> = {
  none: "Sin destino externo",
  sftp: "Servidor SFTP",
  s3: "Almacenamiento S3",
  fake: "Destino de prueba",
};

export const LOCATION_LABEL: Record<BackupLocation, string> = {
  ambos: "Servidor y destino externo",
  servidor: "Solo en el servidor",
  externo: "Solo en el destino externo",
  ninguno: "Ya no está disponible",
};

export const STATUS_LABEL: Record<PlatformBackupStatus, string> = { procesando: "En curso", ok: "Correcta", fallido: "Falló" };

export const STATUS_TONE: Record<PlatformBackupStatus, Tone> = { procesando: "warn", ok: "ok", fallido: "bad" };

const issueOf = (issues: BackupIssue[], code: BackupIssue["code"]) => issues.find((issue) => issue.code === code) ?? null;

export function dailyState(overview: PlatformBackupsOverview): CardState {
  const issue = issueOf(overview.summary.issues, "diaria_vieja") ?? issueOf(overview.summary.issues, "subida_fallida");
  if (overview.summary.in_progress) return { tone: "warn", badge: "En curso", problem: issue?.detail ?? null };
  if (issue) return { tone: "bad", badge: issue.code === "subida_fallida" ? "No salió del servidor" : "Atrasada", problem: issue.detail };
  return { tone: "ok", badge: "Al día", problem: null };
}

export function pitrState(pitr: PitrState, formatter: (iso: string) => string): CardState {
  if (pitr.stale) return { tone: "bad", badge: pitr.last_archived_at ? `Detenida desde ${formatter(pitr.last_archived_at)}` : "Detenida", problem: pitr.message ?? (pitr.last_failed_at ? `El último envío falló el ${formatter(pitr.last_failed_at)}.` : null) };
  return { tone: "ok", badge: "Al día", problem: null };
}

export function destinationState(destination: DestinationOverview, issues: BackupIssue[]): CardState {
  if (!destination.configured) return { tone: "bad", badge: "Sin destino", problem: issueOf(issues, "sin_destino")?.detail ?? "Las copias no salen del servidor." };
  const encryption = issueOf(issues, "sin_cifrado");
  if (encryption) return { tone: "bad", badge: "Sin cifrar", problem: encryption.detail };
  if (destination.last_test && !destination.last_test.ok) return { tone: "bad", badge: "No responde", problem: destination.last_test.message };
  if (!destination.verified_at) return { tone: "warn", badge: "Sin probar", problem: "Prueba la conexión para confirmar que las copias pueden salir." };
  if (destination.type === "sftp" && !destination.pitr_remote) return { tone: "warn", badge: "Continua solo local", problem: "Con usuario y contraseña SFTP la copia continua se queda en el servidor. Usa una clave SSH para que también salga." };
  return { tone: "ok", badge: "Al día", problem: null };
}

export function testState(last: PlatformBackupItem | null, issues: BackupIssue[]): CardState {
  const issue = issueOf(issues, "prueba_vieja");
  if (last?.status === "procesando") return { tone: "warn", badge: "En curso", problem: null };
  if (issue) return { tone: issue.severity === "error" ? "bad" : "warn", badge: last === null ? "Nunca" : issue.severity === "error" ? "Falló" : "Antigua", problem: issue.detail };
  return { tone: "ok", badge: "Al día", problem: null };
}

export function stepsSummary(steps: BackupStep[]): string {
  const failed = steps.find((step) => !step.ok);
  if (failed) return `Falló en «${failed.step}»`;
  const seconds = steps.reduce((sum, step) => sum + step.seconds, 0);
  return `${steps.length} pasos en ${seconds < 60 ? `${Math.round(seconds)} s` : `${Math.round(seconds / 60)} min`}`;
}
