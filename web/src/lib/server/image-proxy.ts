import { apiFile } from "./api";

const API_URL = process.env.API_INTERNAL_URL ?? process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

const IMAGE_TYPES = ["image/jpeg", "image/png", "image/webp", "image/svg+xml"];

const notFound = () => new Response(null, { status: 404 });

function relay(upstream: Response | null, cache: string): Response {
  const type = upstream?.headers.get("content-type") ?? "";
  if (!upstream?.ok || !upstream.body || !IMAGE_TYPES.includes(type)) return new Response(null, { status: upstream?.status === 404 ? 404 : 502 });
  return new Response(upstream.body, { status: 200, headers: { "Content-Type": type, "Cache-Control": cache, "X-Content-Type-Options": "nosniff", "Content-Security-Policy": "default-src 'none'; style-src 'unsafe-inline'; sandbox" } });
}

export async function publicBlogImage(id: string): Promise<Response> {
  if (!UUID.test(id)) return notFound();
  const upstream = await fetch(`${API_URL}/public/blog/images/${id}`, { headers: { Accept: "image/*" }, next: { revalidate: 86400 } }).catch(() => null);
  return relay(upstream, "public, max-age=86400, immutable");
}

export async function agencyBlogImage(id: string): Promise<Response> {
  if (!UUID.test(id)) return notFound();
  return relay(await apiFile(`/cms/images/${id}`).catch(() => null), "private, max-age=3600");
}
