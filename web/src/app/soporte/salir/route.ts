import type { NextRequest } from "next/server";
import { apiFetch } from "@/lib/server/api";
import { redirectTo } from "@/lib/server/redirect";
import { endSession } from "@/lib/server/session";
import { supportReturn } from "@/lib/support-session";

export async function GET(request: NextRequest) {
  const result = await apiFetch<{ tenant_code: string }>("/me/support-session", { method: "DELETE" });
  if (result.ok || result.status === 401) await endSession("agency");
  return redirectTo(request, supportReturn(result.data?.tenant_code));
}
