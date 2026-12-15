"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/server/api";

export interface FollowUpActionState {
  message: string | null;
  done: boolean;
}

const MOVES = { pause: "pause", resume: "resume", stop: "stop" } as const;

export async function changeQuoteFollowUp(_state: FollowUpActionState, form: FormData): Promise<FollowUpActionState> {
  const code = String(form.get("code") ?? "");
  const move = MOVES[String(form.get("move") ?? "") as keyof typeof MOVES];
  if (!code || !move) return { message: "Acción no disponible.", done: false };
  const note = String(form.get("note") ?? "").trim();
  const result = await apiFetch(`/quotes/${encodeURIComponent(code)}/follow-up/${move}`, { method: "POST", body: note ? { note } : {} });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "No pudimos cambiar el seguimiento.", done: false };
  }
  revalidatePath(`/cotizaciones/${code}`);
  return { message: null, done: true };
}
