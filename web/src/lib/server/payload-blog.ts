import "server-only";
import { cache } from "react";
import type { PayloadPost } from "@/lib/payload-blog";
import type { ShowcaseListing } from "@/lib/vitrina";
import { apiFetch } from "./api";

const PAYLOAD_URL = (process.env.PAYLOAD_INTERNAL_URL ?? "").replace(/\/$/, "");

export function payloadConfigured(): boolean {
  return PAYLOAD_URL !== "";
}

export const getPayloadPost = cache(async (slug: string): Promise<PayloadPost | null> => {
  if (!payloadConfigured()) return null;
  const query = new URLSearchParams({ "where[slug][equals]": slug, depth: "2", locale: "es", limit: "1" });
  try {
    const response = await fetch(`${PAYLOAD_URL}/api/posts?${query}`, { headers: { Accept: "application/json" }, next: { revalidate: 60, tags: [`payload:post:${slug}`] } });
    if (!response.ok) return null;
    const body = (await response.json()) as { docs?: PayloadPost[] };
    return body.docs?.[0] ?? null;
  } catch {
    return null;
  }
});

export const getListingsBySlug = cache(async (slugs: string[]): Promise<Record<string, ShowcaseListing>> => {
  const results = await Promise.all(slugs.map((slug) => apiFetch<ShowcaseListing>(`/showcase/listings/${encodeURIComponent(slug)}`, { auth: false })));
  return Object.fromEntries(results.flatMap((result, index) => (result.ok && result.data ? [[slugs[index], result.data] as const] : [])));
});
