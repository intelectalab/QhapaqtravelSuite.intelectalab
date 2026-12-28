import "server-only";
import { createHash, randomUUID } from "node:crypto";
import { headers as requestHeaders } from "next/headers";
import type { ApiErrorBody } from "@/lib/api/types";
import { errorHelpOf } from "@/lib/help";
import type { Realm } from "@/lib/realms";
import { classifyHost } from "@/lib/site-host";
import { sessionToken } from "./session";
import { visitorHeaders } from "./visitor";

const API_URL = process.env.API_INTERNAL_URL ?? process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

const IDEMPOTENCY_WINDOW_MS = 120_000;

const SUBJECT_HEADERS = ["cookie", "x-order-token", "x-session-token"];

export interface ApiResult<T> {
  ok: boolean;
  status: number;
  data: T | null;
  error: (Partial<ApiErrorBody> & Pick<ApiErrorBody, "message">) | null;
}

function headerValue(headers: Record<string, string>, name: string): string | undefined {
  const key = Object.keys(headers).find((candidate) => candidate.toLowerCase() === name);
  return key === undefined ? undefined : headers[key];
}

async function visitor(): Promise<string> {
  try {
    const incoming = await requestHeaders();
    return `${incoming.get("x-forwarded-for") ?? incoming.get("x-real-ip") ?? ""}|${incoming.get("user-agent") ?? ""}`;
  } catch {
    return "";
  }
}

async function browserAgent(): Promise<Record<string, string>> {
  try {
    const agent = (await requestHeaders()).get("user-agent");
    return agent ? { "User-Agent": agent } : {};
  } catch {
    return {};
  }
}

async function writeHeaders(method: string, path: string, body: unknown, token: string | null, extra: Record<string, string>): Promise<Record<string, string>> {
  if (method === "GET") return {};
  const result: Record<string, string> = {};
  const lockVersion = body !== null && typeof body === "object" ? (body as Record<string, unknown>).lock_version : undefined;
  if (headerValue(extra, "if-match") === undefined && (typeof lockVersion === "number" || (typeof lockVersion === "string" && /^\d+$/.test(lockVersion)))) {
    result["If-Match"] = String(lockVersion);
  }
  if (!headerValue(extra, "idempotency-key")) {
    const subject = token ?? SUBJECT_HEADERS.map((name) => headerValue(extra, name)).find(Boolean) ?? (await visitor());
    const bucket = Math.floor(Date.now() / IDEMPOTENCY_WINDOW_MS);
    result["Idempotency-Key"] = createHash("sha256").update(`${subject}|${method}|${path}|${JSON.stringify(body ?? null)}|${bucket}`).digest("hex");
  }
  return result;
}

export async function apiFetch<T>(path: string, init: { method?: string; body?: unknown; form?: FormData; token?: string | null; auth?: boolean; realm?: Realm; raw?: boolean; headers?: Record<string, string> } = {}): Promise<ApiResult<T>> {
  const token = init.token !== undefined ? init.token : init.auth === false ? null : await sessionToken(init.realm);
  const method = (init.method ?? "GET").toUpperCase();
  const extra = Object.fromEntries(Object.entries(init.headers ?? {}).filter(([, value]) => value !== ""));
  const response = await fetch(`${API_URL}${path}`, {
    method,
    headers: {
      Accept: "application/json",
      ...(await browserAgent()),
      ...(await visitorHeaders()),
      ...(init.body !== undefined && init.form === undefined ? { "Content-Type": "application/json" } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(init.form !== undefined ? { "Idempotency-Key": randomUUID() } : await writeHeaders(method, path, init.body, token, extra)),
      ...extra,
    },
    body: init.form ?? (init.body !== undefined ? JSON.stringify(init.body) : undefined),
    cache: "no-store",
  });

  const payload = await response.json().catch(() => null);
  if (response.ok) return { ok: true, status: response.status, data: ((init.raw ? payload : payload?.data) ?? null) as T, error: null };

  return {
    ok: false,
    status: response.status,
    data: null,
    error: {
      code: payload?.code ?? payload?.error,
      message: payload?.message ?? "No pudimos conectar con el servidor. Inténtalo de nuevo en unos segundos.",
      errors: payload?.errors,
      details: payload?.details,
      help: errorHelpOf(payload?.help) ?? undefined,
    },
  };
}

export async function apiFile(path: string, realm?: Realm): Promise<Response> {
  const token = await sessionToken(realm);
  return fetch(`${API_URL}${path}`, { headers: { Accept: "*/*", ...(await visitorHeaders()), ...(token ? { Authorization: `Bearer ${token}` } : {}) }, cache: "no-store" });
}

export function tenantSlugFrom(host: string | null): string | undefined {
  const site = classifyHost(host);
  return site.kind === "agency" ? site.subdomain : undefined;
}
