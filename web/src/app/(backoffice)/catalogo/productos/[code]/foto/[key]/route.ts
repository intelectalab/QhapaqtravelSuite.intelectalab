import { apiFile } from "@/lib/server/api";

const TEXT = { "Content-Type": "text/plain; charset=utf-8" };

export async function GET(_request: Request, { params }: RouteContext<"/catalogo/productos/[code]/foto/[key]">) {
  const { code, key } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(key)) return new Response("La foto no existe.", { status: 404, headers: TEXT });
  const upstream = await apiFile(`/catalog/products/${encodeURIComponent(code)}/media/${encodeURIComponent(key)}/file`);
  if (!upstream.ok || !upstream.body) {
    const status = [401, 403, 404].includes(upstream.status) ? upstream.status : 502;
    return new Response(status === 404 ? "La foto no existe." : "No pudimos cargar la foto.", { status, headers: TEXT });
  }
  return new Response(upstream.body, {
    status: 200,
    headers: { "Content-Type": upstream.headers.get("content-type") ?? "image/jpeg", "Cache-Control": "private, max-age=3600", "Content-Security-Policy": "default-src 'none'; style-src 'unsafe-inline'", "X-Content-Type-Options": "nosniff" },
  });
}
