"use server";

import { revalidatePath } from "next/cache";
import { SEARCH_MIN, type SearchHit, type SearchResult } from "@/lib/account";
import type { AdminActionState } from "@/lib/admin";
import { apiFetch } from "@/lib/server/api";

const text = (form: FormData, field: string) => String(form.get(field) ?? "").trim();

async function send(path: string, method: string, body: Record<string, unknown>, failure: string): Promise<AdminActionState> {
  const result = await apiFetch(`/platform${path}`, { method, body, realm: "platform" });
  if (!result.ok) {
    const first = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { done: false, message: first ?? result.error?.message ?? failure };
  }
  revalidatePath("/plataforma", "layout");
  return { done: true, message: null };
}

export async function readPlatformNotifications(): Promise<number | null> {
  const result = await apiFetch<{ marked: number }>("/platform/notifications/read-all", { method: "POST", body: {}, realm: "platform" });
  return result.ok && result.data ? result.data.marked : null;
}

export async function savePlatformSettings(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const section = text(form, "section");
  const lock_version = Number(text(form, "lock_version"));
  const body: Record<string, unknown> =
    section === "issuer"
      ? { name: text(form, "name"), ruc: text(form, "ruc"), address: text(form, "address"), email: text(form, "email"), web: text(form, "web") || null }
      : section === "taxes"
        ? { igv_pct: text(form, "igv_pct") }
        : section === "jobs"
          ? { catch_up: form.get("catch_up") === "on" }
          : section === "oauth"
            ? { code_minutes: text(form, "code_minutes"), access_minutes: text(form, "access_minutes"), refresh_days: text(form, "refresh_days") }
            : {
              trial_days: text(form, "trial_days").split(/[\s,;]+/).filter(Boolean).map(Number),
              usage_warn_pct: text(form, "usage_warn_pct"),
              api_key_days: text(form, "api_key_days"),
            };
  return send(`/settings/${encodeURIComponent(section)}`, "PATCH", { ...body, lock_version }, "No pudimos guardar la configuración.");
}

export async function saveFormProtection(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  return send("/settings/form-protection", "PUT", { enabled: form.get("enabled") === "on", site_key: text(form, "site_key"), secret: text(form, "secret") }, "No pudimos guardar la protección de formularios.");
}

export async function saveMfaPolicy(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const roles = [...form.keys()].filter((key) => key.startsWith("role_") && form.get(key) === "on").map((key) => key.slice(5));
  return send("/settings/mfa-policy", "PUT", { off: form.get("off") === "on", mode: text(form, "mode") || "obligatoria", roles, console: form.get("console") === "on" }, "No pudimos guardar la verificación en dos pasos.");
}

export async function saveSubscriptionGateway(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const credentials = Object.fromEntries([...form.entries()].filter(([key, value]) => key.startsWith("credentials[") && typeof value === "string" && value.trim() !== "").map(([key, value]) => [key.slice(12, -1), String(value).trim()]));
  return send("/settings/subscription-gateway", "PUT", { provider: text(form, "provider"), mode: text(form, "mode") || "sandbox", enabled: form.get("enabled") === "on", credentials }, "No pudimos guardar la pasarela de cobro.");
}

export async function testSubscriptionGateway(): Promise<AdminActionState> {
  const result = await apiFetch<{ check_status: string | null; check_message: string | null }>("/platform/settings/subscription-gateway/test", { method: "POST", body: {}, realm: "platform" });
  revalidatePath("/plataforma/integraciones/cobro-de-suscripciones");
  if (!result.ok || !result.data) return { done: false, message: result.error?.message ?? "No pudimos probar la conexión." };
  return result.data.check_status === "ok" ? { done: true, message: null } : { done: false, message: result.data.check_message ?? "La prueba de conexión falló." };
}

export async function saveOutgoingMail(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const port = text(form, "port");
  const body = {
    enabled: form.get("enabled") === "on",
    provider: text(form, "provider") || "propio",
    host: text(form, "host"),
    port: port === "" ? null : Number(port),
    encryption: text(form, "encryption") || "ssl",
    username: text(form, "username"),
    password: String(form.get("password") ?? ""),
    from_address: text(form, "from_address"),
    from_name: text(form, "from_name"),
    ses_webhook_secret: String(form.get("ses_webhook_secret") ?? "") || null,
  };
  return send("/settings/outgoing-mail", "PUT", body, "No pudimos guardar el correo de salida.");
}

export async function sendOutgoingMailTest(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const port = text(form, "port");
  const draft = form.has("host")
    ? { host: text(form, "host"), port: port === "" ? null : Number(port), encryption: text(form, "encryption") || "ssl", username: text(form, "username"), password: String(form.get("password") ?? ""), from_address: text(form, "from_address"), from_name: text(form, "from_name") }
    : {};
  return send("/settings/outgoing-mail/test", "POST", { to: text(form, "to"), ...draft }, "No pudimos enviar el correo de prueba.");
}

export async function savePlatformBranding(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  return send("/branding", "PUT", { brand: text(form, "brand"), accent: text(form, "accent"), menu: text(form, "menu"), tile_variant: text(form, "tile_variant") }, "No pudimos guardar la apariencia.");
}

export async function choosePlatformLogo(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const result = await send("/branding/logo", "PUT", { mark: text(form, "mark") }, "No pudimos cambiar el logo.");
  if (result.done) revalidatePath("/", "layout");
  return result;
}

export async function savePlatformProduct(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  const result = await send("/branding/product", "PUT", { name: text(form, "name"), legal_name: text(form, "legal_name"), assistant: text(form, "assistant") }, "No pudimos guardar el nombre del producto.");
  if (result.done) revalidatePath("/", "layout");
  return result;
}

export async function resetPlatformBranding(_state: AdminActionState, form: FormData): Promise<AdminActionState> {
  return send("/branding/reset", "POST", { reason: text(form, "reason") }, "No pudimos restablecer la apariencia.");
}

export async function searchPlatform(query: string): Promise<SearchResult> {
  const term = query.trim();
  if (term.length < SEARCH_MIN) return { items: [], scope: "platform", message: null };
  const result = await apiFetch<SearchHit[]>(`/platform/search?q=${encodeURIComponent(term)}`, { realm: "platform" });
  if (!result.ok || !result.data) return { items: [], scope: "platform", message: result.error?.message ?? "No pudimos buscar en este momento." };
  return { items: result.data, scope: "platform", message: null };
}
