import { NextResponse, type NextRequest } from "next/server";
import { isHelpSignal } from "@/lib/help";
import { apiFetch } from "@/lib/server/api";

export const dynamic = "force-dynamic";

export async function POST(request: NextRequest) {
  const body: unknown = await request.json().catch(() => null);
  if (!isHelpSignal(body)) return new NextResponse(null, { status: 204 });
  await apiFetch("/help/signals", { method: "POST", body: { ...body } });
  return new NextResponse(null, { status: 204, headers: { "Cache-Control": "no-store" } });
}
