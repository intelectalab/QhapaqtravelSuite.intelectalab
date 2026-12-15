"use server";

import type { AdminActionState } from "@/lib/admin";
import { flag, sendAdmin, text } from "@/lib/server/admin";

const PATH = "/admin/configuracion";

const SWITCHES: Record<string, string[]> = { currency: ["price_with_tax", "foreign_zero_tax", "debit_note_receivable"], operations: ["noshow_notify_advisor", "noshow_incident", "b2b_agreement_email", "quote_offers_in_documents", "portal_doc_replace", "qr_requires_in_progress", "qr_offline", "shared_auto_join", "shared_split_language", "docs_client_locale", "schedule_warnings", "b2b_white_label", "cash_advance_in_profit"], catalog: ["dynamic_rule_names_b2b", "b2b_net_follows_season", "b2b_pvp_web_rules", "quote_b2b_agency_rules"] };

const LISTS: Record<string, string[]> = { currency: ["debit_note_reasons"] };

export async function updateSettings(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const section = text(form, "section") ?? "";
  const body: Record<string, unknown> = {};
  form.forEach((value, key) => {
    if (key === "section" || key.startsWith("$") || typeof value !== "string") return;
    body[key] = value.trim() === "" ? null : value.trim();
  });
  for (const key of SWITCHES[section] ?? []) body[key] = flag(form, key);
  for (const key of LISTS[section] ?? []) body[key] = form.getAll(key).map(String);
  return sendAdmin(`/settings/${encodeURIComponent(section)}`, "PATCH", body, PATH);
}

const WEEK_DAYS = ["mon", "tue", "wed", "thu", "fri", "sat", "sun"] as const;

export async function updateBusinessHours(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const days = Object.fromEntries(WEEK_DAYS.map((day) => [day, { open: flag(form, `${day}_open`), from: text(form, `${day}_from`) ?? null, to: text(form, `${day}_to`) ?? null }]));
  return sendAdmin("/settings/business-hours", "PUT", { days, lock_version: text(form, "lock_version") ?? null }, PATH, "No pudimos guardar el horario.");
}

export async function updateSequence(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  return sendAdmin("/settings/sequences", "PATCH", { doc_type: text(form, "doc_type"), series: text(form, "series"), prefix: text(form, "prefix")?.toUpperCase(), next_number: text(form, "next_number") }, PATH);
}

export async function createSequence(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  return sendAdmin("/settings/sequences", "POST", { doc_type: text(form, "doc_type"), prefix: text(form, "prefix")?.toUpperCase(), next_number: text(form, "next_number"), pad_width: text(form, "pad_width"), year_reset: flag(form, "year_reset") }, PATH, "No pudimos crear la serie.");
}

export async function updateMfaRoles(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const roles = [...form.keys()].filter((key) => key.startsWith("role_") && flag(form, key)).map((key) => key.slice(5));
  return sendAdmin("/settings/security", "PUT", { off: flag(form, "off"), roles, lock_version: text(form, "lock_version") ?? null }, PATH, "No pudimos guardar la verificación en dos pasos.");
}

export async function updateAgencyLockout(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const number = (key: string) => (text(form, key) ? Number(text(form, key)) : null);
  return sendAdmin("/settings/security/lockout", "PUT", { attempts: number("attempts"), minutes: number("minutes") }, PATH, "No pudimos guardar el bloqueo por intentos fallidos.");
}
