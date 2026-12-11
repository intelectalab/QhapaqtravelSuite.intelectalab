"use server";

import { redirect } from "next/navigation";
import { apiFetch } from "@/lib/server/api";
import { signOut, type FormState } from "@/lib/server/auth";
import { REALMS, type Realm } from "@/lib/realms";

export async function acceptInvitation(_state: FormState, form: FormData): Promise<FormState> {
  return accept("/auth/invitations", form);
}

export async function acceptConsoleInvitation(_state: FormState, form: FormData): Promise<FormState> {
  return accept("/platform/auth/invitations", form);
}

async function accept(base: string, form: FormData): Promise<FormState> {
  const token = String(form.get("token") ?? "");
  const password = String(form.get("password") ?? "");
  const confirmation = String(form.get("password_confirmation") ?? "");
  const result = await apiFetch<{ email: string; home?: string }>(`${base}/${encodeURIComponent(token)}/accept`, { method: "POST", auth: false, body: { password, password_confirmation: confirmation } });

  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "No pudimos activar tu cuenta." };
  }

  for (const realm of Object.keys(REALMS) as Realm[]) await signOut(realm);

  const home = result.data?.home;
  const next = home && home.startsWith("/") && !home.startsWith("//") ? `&next=${encodeURIComponent(home)}` : "";
  redirect(`/login?activada=${encodeURIComponent(result.data?.email ?? "")}${next}`);
}
