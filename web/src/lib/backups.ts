export type BackupStatus = "en_cola" | "procesando" | "disponible" | "fallido" | "vencido";

export interface BackupItem {
  code: string;
  trigger: string;
  trigger_label: string;
  status: BackupStatus;
  status_label: string;
  requested_by: string | null;
  size_bytes: number | null;
  rows: number;
  sheets: number;
  created_at: string;
  finished_at: string | null;
  expires_at: string;
  error: string | null;
  can_download: boolean;
}

export interface BackupSchedule {
  frequency: "off" | "weekly" | "monthly";
  weekday?: number;
  monthday?: number;
  time: string;
}

export interface BackupsOverview {
  items: BackupItem[];
  schedule: BackupSchedule;
  summary: {
    last: { code: string; finished_at: string | null; size_bytes: number | null; expires_at: string } | null;
    next_scheduled_at: string | null;
    in_progress: string | null;
  };
  options: { frequencies: { value: string; label: string }[]; retention_days: number };
}

export interface TrashItem {
  table: string;
  id: string;
  module: string;
  label: string;
  deleted_by: string | null;
  deleted_at: string;
  can_restore: boolean;
}

export interface TrashRecordField {
  key: string;
  label: string;
  kind: "text" | "date" | "datetime";
  value: string;
}

export interface TrashRecord extends TrashItem {
  fields: TrashRecordField[];
}

export interface TrashParent {
  table: string;
  id: string;
  label: string;
  module: string;
  restorable: boolean;
}

export interface RestoreResult {
  ok: boolean;
  message: string | null;
  parent?: TrashParent;
}

export const BACKUP_TONES: Record<BackupStatus, "ok" | "warn" | "bad" | "mute" | "t1"> = {
  en_cola: "t1",
  procesando: "warn",
  disponible: "ok",
  fallido: "bad",
  vencido: "mute",
};

export const WEEKDAYS = ["lunes", "martes", "miércoles", "jueves", "viernes", "sábado", "domingo"];

export function describeSchedule(schedule: BackupSchedule): string {
  if (schedule.frequency === "weekly") return `Cada ${WEEKDAYS[(schedule.weekday ?? 1) - 1]} a las ${schedule.time}`;
  if (schedule.frequency === "monthly") return `El día ${schedule.monthday ?? 1} de cada mes a las ${schedule.time}`;
  return "Sin copia programada";
}

export function restoreMessage(result: RestoreResult): string | null {
  if (result.ok) return null;
  if (result.parent) return `Restaurar primero ${result.parent.label} (${result.parent.module})`;
  return result.message ?? "No pudimos restaurar el registro.";
}

export function deletedWhen(iso: string, now: Date = new Date()): string {
  const days = Math.floor((now.getTime() - new Date(iso).getTime()) / 86_400_000);
  if (days < 1) return "hoy";
  if (days < 7) return "semana";
  if (days < 30) return "mes";
  return "antes";
}
