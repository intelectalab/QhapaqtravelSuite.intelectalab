import type { Tone } from "@/lib/tone";

export type FollowUpStatus = "activa" | "pausada" | "detenida" | "completada" | "sin_iniciar" | "apagada";

export type FollowUpKind = "no_vista" | "vista";

export interface QuoteFollowUpStep {
  step_no: number;
  kind: FollowUpKind;
  kind_label: string;
  purpose: string;
  activity: { code: string; subject: string; status: string } | null;
  client_channel: "email" | "whatsapp" | null;
  client_channel_label: string | null;
  client_status: "enviado" | "omitido" | "fallido" | "apagado";
  client_status_label: string;
  client_detail: string | null;
  executed_at: string;
}

export interface QuoteFollowUp {
  quote: string;
  enabled: boolean;
  status: FollowUpStatus;
  status_label: string;
  situation: { kind: FollowUpKind; label: string };
  started_at: string | null;
  next_at: string | null;
  steps_done: number;
  max_steps: number;
  plan: { step_no: number; at: string }[];
  stop: { reason: string; label: string; detail: string | null; at: string | null; by: string | null } | null;
  paused: { at: string | null; by: string | null } | null;
  client_reminders: boolean;
  purpose: string;
  lock_version: number;
  steps: QuoteFollowUpStep[];
  can: { pause: boolean; resume: boolean; stop: boolean };
}

export interface QuoteFollowUpSettings {
  enabled: boolean;
  first_days: number;
  repeat_days: number;
  max_steps: number;
  client_reminders: boolean;
  unseen_channel: "otro" | "email" | "whatsapp";
  seen_channel: "mismo" | "email" | "whatsapp";
  unseen_message: string;
  seen_message: string;
  defaults: Omit<QuoteFollowUpSettings, "defaults" | "options" | "purpose" | "mail_from_platform" | "whatsapp_ready" | "business_hours" | "lock_version" | "updated_at" | "updated_by" | "can_manage">;
  options: {
    unseen_channel: { value: string; label: string }[];
    seen_channel: { value: string; label: string }[];
    limits: Record<"first_days" | "repeat_days" | "max_steps", [number, number]>;
    variables: string[];
  };
  purpose: string;
  mail_from_platform: boolean;
  whatsapp_ready: boolean;
  business_hours: { summary: string; configured: boolean };
  lock_version: number;
  updated_at: string | null;
  updated_by: string | null;
  can_manage: boolean;
}

export const FOLLOW_UP_TONE: Record<FollowUpStatus, Tone> = {
  activa: "ok",
  pausada: "warn",
  detenida: "mute",
  completada: "t1",
  sin_iniciar: "mute",
  apagada: "mute",
};

export const KIND_TONE: Record<FollowUpKind, Tone> = { no_vista: "warn", vista: "t1" };

export const CLIENT_STATUS_TONE: Record<QuoteFollowUpStep["client_status"], Tone> = { enviado: "ok", omitido: "warn", fallido: "bad", apagado: "mute" };

export const daysLabel = (days: number) => (days === 1 ? "1 día" : `${days} días`);

export const stepsLabel = (steps: number) => (steps === 1 ? "1 paso" : `${steps} pasos`);
