import { NextResponse, type NextRequest } from "next/server";
import { apiFetch } from "@/lib/server/api";

export const dynamic = "force-dynamic";

const NO_STORE = { "Cache-Control": "no-store" };

export async function GET() {
  const result = await apiFetch<{ enabled: boolean; channel: string; event: string }>("/me/realtime");
  if (!result.ok || !result.data) return NextResponse.json({ enabled: false }, { status: result.status || 503, headers: NO_STORE });
  return NextResponse.json(result.data, { headers: NO_STORE });
}

export async function POST(request: NextRequest) {
  const body = (await request.json().catch(() => null)) as { socket_id?: unknown; channel_name?: unknown } | null;
  const socket = typeof body?.socket_id === "string" ? body.socket_id : "";
  const channel = typeof body?.channel_name === "string" ? body.channel_name : "";
  const result = await apiFetch<{ auth?: string }>("/broadcasting/auth", { method: "POST", body: { socket_id: socket, channel_name: channel }, raw: true });
  if (!result.ok || !result.data?.auth) return NextResponse.json({ message: result.error?.message ?? null }, { status: result.status || 503, headers: NO_STORE });
  return NextResponse.json({ auth: result.data.auth }, { headers: NO_STORE });
}
