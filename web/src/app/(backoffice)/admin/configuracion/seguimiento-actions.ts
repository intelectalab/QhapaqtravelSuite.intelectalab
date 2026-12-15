"use server";

import type { AdminActionState } from "@/lib/admin";
import { flag, sendAdmin, text } from "@/lib/server/admin";

const number = (form: FormData, key: string) => {
  const value = text(form, key);
  return value === undefined ? undefined : Number(value);
};

export async function updateQuoteFollowUp(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  return sendAdmin(
    "/settings/quote-follow-up",
    "PUT",
    {
      enabled: flag(form, "enabled"),
      first_days: number(form, "first_days"),
      repeat_days: number(form, "repeat_days"),
      max_steps: number(form, "max_steps"),
      client_reminders: flag(form, "client_reminders"),
      unseen_channel: text(form, "unseen_channel"),
      seen_channel: text(form, "seen_channel"),
      unseen_message: text(form, "unseen_message"),
      seen_message: text(form, "seen_message"),
      lock_version: text(form, "lock_version") ?? null,
    },
    "/admin/configuracion",
    "No pudimos guardar el seguimiento de cotizaciones.",
  );
}
