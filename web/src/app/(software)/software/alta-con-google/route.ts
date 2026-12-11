import type { NextRequest } from "next/server";
import { apiFetch } from "@/lib/server/api";
import { redirectTo } from "@/lib/server/redirect";

const SIGNUP = "/software/suscribirse";

export async function GET(request: NextRequest) {
  const code = request.nextUrl.searchParams.get("code") ?? "";
  const state = request.nextUrl.searchParams.get("state") ?? "";
  if (code === "" || state === "") return redirectTo(request, `${SIGNUP}?google=cancelado`);

  const result = await apiFetch<{ ticket: string; plan: string; cycle: string }>("/public/landing/google/callback", { method: "POST", body: { code, state }, auth: false });
  if (!result.ok || !result.data) return redirectTo(request, `${SIGNUP}?google=error`);

  const params = new URLSearchParams({ plan: result.data.plan, ciclo: result.data.cycle, google: result.data.ticket });
  return redirectTo(request, `${SIGNUP}?${params}`);
}
