import "server-only";
import { redirect } from "next/navigation";
import { z } from "zod";
import { REALMS, realmFor, type Realm } from "@/lib/realms";
import { apiFetch } from "./api";
import { completeMfa, endSession, sessionToken, startSession } from "./session";

export interface FormState {
  message: string | null;
  fields?: Record<string, string>;
}

interface SessionData {
  token?: string;
  mfa_required: boolean;
  home: string;
  realm?: Realm;
  mfa_enrolled?: boolean;
  recovery_codes?: string[];
}

const API_PREFIX: Record<Realm, string> = { agency: "", platform: "/platform" };

const loginSchema = z.object({
  email: z.string().trim().min(1, "Escribe tu correo.").email("Escribe un correo válido."),
  password: z.string().min(1, "Escribe tu contraseña."),
});

const mfaSchema = z.object({
  code: z.string().trim().regex(/^(\d{3}\s?\d{3}|[A-Za-z0-9]{4}-?[A-Za-z0-9]{4})$/, "Escribe los 6 dígitos de tu aplicación o un código de recuperación."),
});

function failureMessage(result: { status: number; error: { code?: string; message: string } | null }, fallback: string): string {
  if (result.status === 429 && result.error?.code !== "ACCOUNT_LOCKED") return "Hiciste varios intentos seguidos. Espera un minuto y vuelve a intentarlo.";
  return result.error?.message ?? fallback;
}

function safeNext(value: FormDataEntryValue | null, realm: Realm, fallback: string): string {
  const next = typeof value === "string" ? value : "";
  const inside = realmFor(next) === realm;
  return next.startsWith("/") && !next.startsWith("//") && inside ? next : fallback;
}

export async function signIn(form: FormData, extra: Record<string, unknown> = {}): Promise<FormState> {
  const parsed = loginSchema.safeParse({ email: form.get("email"), password: form.get("password") });
  if (!parsed.success) return { message: parsed.error.issues[0].message, fields: { email: String(form.get("email") ?? "") } };

  const result = await apiFetch<SessionData>("/auth/login", { method: "POST", auth: false, body: { ...parsed.data, ...extra, device_name: "web" } });

  if (!result.ok || !result.data?.token) {
    const message = failureMessage(result, "No pudimos iniciar tu sesión.");
    return { message, fields: { email: parsed.data.email } };
  }

  const realm = result.data.realm ?? "agency";
  await startSession(result.data.token, result.data.mfa_required, realm);
  const next = safeNext(form.get("next"), realm, result.data.home);
  const setup = result.data.mfa_required && result.data.mfa_enrolled === false ? "configurar=1&" : "";
  redirect(result.data.mfa_required ? `${REALMS[realm].mfaPage}?${setup}next=${encodeURIComponent(next)}` : next);
}

export async function confirmMfa(realm: Realm, form: FormData): Promise<FormState> {
  const parsed = mfaSchema.safeParse({ code: form.get("code") });
  if (!parsed.success) return { message: parsed.error.issues[0].message };

  const result = await apiFetch<SessionData>(`${API_PREFIX[realm]}/auth/mfa/verify`, { method: "POST", body: parsed.data, realm });
  if (!result.ok || !result.data) {
    if (result.status === 401) redirect(REALMS[realm].logout);
    const message = failureMessage(result, "No pudimos verificar el código.");
    return { message };
  }

  await completeMfa(realm);
  redirect(safeNext(form.get("next"), realm, result.data.home));
}

export async function signOut(realm: Realm): Promise<void> {
  if (await sessionToken(realm)) await apiFetch(`${API_PREFIX[realm]}/auth/logout`, { method: "POST", realm });
  await endSession(realm);
}

export interface MfaSetupState {
  message: string | null;
  secret?: string;
  uri?: string;
  qr?: string;
  codes?: string[];
  next?: string;
}

export async function startMfaSetup(realm: Realm = "agency"): Promise<MfaSetupState> {
  const result = await apiFetch<{ secret: string; otpauth_uri: string; qr_data_uri?: string }>(`${API_PREFIX[realm]}/me/mfa/enroll`, { method: "POST", realm });
  if (result.status === 401) redirect(REALMS[realm].logout);
  if (!result.ok || !result.data) return { message: result.error?.message ?? "No pudimos generar tu clave." };
  return { message: null, secret: result.data.secret, uri: result.data.otpauth_uri, qr: result.data.qr_data_uri };
}

export async function confirmMfaSetup(state: MfaSetupState, form: FormData, realm: Realm = "agency"): Promise<MfaSetupState> {
  const parsed = z.string().trim().regex(/^\d{3}\s?\d{3}$/, "El código tiene 6 dígitos.").safeParse(form.get("code"));
  if (!parsed.success) return { ...state, message: parsed.error.issues[0].message };

  const result = await apiFetch<SessionData>(`${API_PREFIX[realm]}/me/mfa/confirm`, { method: "POST", body: { code: parsed.data }, realm });
  if (result.status === 401) redirect(REALMS[realm].logout);
  if (!result.ok || !result.data) return { ...state, message: failureMessage(result, "No pudimos confirmar el código.") };

  await completeMfa(realm);
  const next = safeNext(form.get("next"), realm, result.data.home);
  if (!result.data.recovery_codes?.length) redirect(next);
  return { message: null, codes: result.data.recovery_codes, next };
}
