"use server";

import { revalidatePath } from "next/cache";
import { platformSend, type ConsoleResult } from "@/lib/server/platformConsole";

const text = (form: FormData, field: string) => String(form.get(field) ?? "").trim();

const userPath = (form: FormData, suffix = "") => `/console-users/${encodeURIComponent(text(form, "id"))}${suffix}`;

async function finish(result: Promise<ConsoleResult>): Promise<ConsoleResult> {
  const outcome = await result;
  revalidatePath("/plataforma/usuarios");
  return outcome;
}

export async function inviteConsoleUser(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return finish(platformSend("/console-users", "POST", { name: text(form, "name"), email: text(form, "email"), role: text(form, "role"), mfa_exempt: form.get("mfa_exempt") === "on" }, "No pudimos enviar la invitación."));
}

export async function updateConsoleUser(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return finish(platformSend(userPath(form), "PATCH", { name: text(form, "name"), role: text(form, "role"), mfa_exempt: form.get("mfa_exempt") === "on" }, "No pudimos guardar los cambios."));
}

export async function setConsoleUserStatus(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return finish(platformSend(userPath(form, text(form, "active") === "1" ? "/reactivate" : "/deactivate"), "POST", {}, "No pudimos cambiar el estado del usuario."));
}

export async function resendConsoleInvitation(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return finish(platformSend(userPath(form, "/resend-invitation"), "POST", {}, "No pudimos reenviar la invitación."));
}

export async function resetConsoleMfa(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return finish(platformSend(userPath(form, "/reset-mfa"), "POST", {}, "No pudimos reiniciar la verificación en dos pasos."));
}
