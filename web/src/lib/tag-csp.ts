import type { ExtraSources } from "./security-headers";
import { cspSources } from "./site-tags";

const API_URL = process.env.API_INTERNAL_URL ?? process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

const SITES_DOMAIN = process.env.NEXT_PUBLIC_APP_DOMAIN ?? "localhost";

const TTL_MS = 60_000;

const SITE_PATH = /^\/sitio\/([a-z0-9-]{2,40})(\/.*)?$/;

const cache = new Map<string, { at: number; sources: ExtraSources }>();

export function tagTarget(pathname: string): { host: string; path: string } | null {
  const site = SITE_PATH.exec(pathname);
  return site ? { host: `${site[1]}.${SITES_DOMAIN}`, path: site[2] || "/" } : null;
}

export function tagDirectives(domains: string[]): ExtraSources {
  const sources = cspSources(domains);
  return sources.length === 0 ? {} : { script: sources, connect: sources, frame: sources };
}

export async function tagSources(pathname: string): Promise<ExtraSources> {
  const target = tagTarget(pathname);
  if (!target) return {};
  const key = `${target.host}|${target.path}`;
  const hit = cache.get(key);
  if (hit && Date.now() - hit.at < TTL_MS) return hit.sources;
  let sources: ExtraSources = {};
  try {
    const response = await fetch(`${API_URL}/public/site/tags?path=${encodeURIComponent(target.path.slice(0, 300))}`, { headers: { Accept: "application/json", "X-Forwarded-Host": target.host }, cache: "no-store" });
    const domains = response.ok ? ((await response.json())?.data?.csp_domains ?? []) : [];
    sources = tagDirectives(Array.isArray(domains) ? domains.filter((domain): domain is string => typeof domain === "string") : []);
  } catch {
    sources = {};
  }
  if (cache.size > 500) cache.clear();
  cache.set(key, { at: Date.now(), sources });
  return sources;
}
