import { apiFile } from "@/lib/server/api";

export async function GET(_request: Request, { params }: RouteContext<"/agencia/foto/[key]">) {
  const { key } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(key)) return new Response(null, { status: 404 });
  const upstream = await apiFile(`/b2b/catalog-photos/${encodeURIComponent(key)}`);
  if (!upstream.ok || !upstream.body) return new Response(null, { status: [401, 403, 404].includes(upstream.status) ? upstream.status : 502 });
  return new Response(upstream.body, { status: 200, headers: { "Content-Type": upstream.headers.get("content-type") ?? "image/jpeg", "Cache-Control": "private, max-age=3600", "X-Content-Type-Options": "nosniff" } });
}
