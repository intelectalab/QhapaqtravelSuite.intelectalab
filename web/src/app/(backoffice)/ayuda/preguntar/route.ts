import { NextResponse, type NextRequest } from "next/server";
import type { HelpAnswer } from "@/lib/help";
import { apiFetch } from "@/lib/server/api";

export const dynamic = "force-dynamic";

export async function POST(request: NextRequest) {
  const body = (await request.json().catch(() => null)) as { question?: unknown; path?: unknown } | null;
  const question = typeof body?.question === "string" ? body.question.slice(0, 500) : "";
  const path = typeof body?.path === "string" ? body.path.slice(0, 300) : null;
  const result = await apiFetch<HelpAnswer>("/help/assistant", { method: "POST", body: { question, path } });

  if (!result.ok || !result.data) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return NextResponse.json({ message: firstError ?? result.error?.message ?? null }, { status: result.status || 503, headers: { "Cache-Control": "no-store" } });
  }

  return NextResponse.json({ data: result.data }, { headers: { "Cache-Control": "no-store" } });
}
