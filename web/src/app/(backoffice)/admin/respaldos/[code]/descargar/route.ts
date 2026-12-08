import { apiFile } from "@/lib/server/api";

const PASSTHROUGH = ["content-type", "content-length", "content-disposition"];

const MESSAGES: Record<number, string> = {
  401: "Tu sesión venció. Vuelve a ingresar para descargar el respaldo.",
  403: "Tu rol no puede descargar respaldos.",
  404: "El respaldo no existe o todavía no está listo.",
  410: "El respaldo venció. Pide uno nuevo con «Hacer respaldo ahora».",
};

export async function GET(_request: Request, { params }: RouteContext<"/admin/respaldos/[code]/descargar">) {
  const { code } = await params;
  const upstream = await apiFile(`/admin/backups/${encodeURIComponent(code)}/download`);
  if (!upstream.ok || !upstream.body) {
    const status = upstream.status in MESSAGES ? upstream.status : 502;
    return Response.json({ message: MESSAGES[status] ?? "No pudimos descargar el respaldo." }, { status, headers: { "Cache-Control": "no-store" } });
  }
  const headers = new Headers({ "Cache-Control": "private, no-store", "X-Content-Type-Options": "nosniff" });
  for (const name of PASSTHROUGH) {
    const value = upstream.headers.get(name);
    if (value) headers.set(name, value);
  }
  return new Response(upstream.body, { status: 200, headers });
}
