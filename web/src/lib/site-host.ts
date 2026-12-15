const API_URL = process.env.API_INTERNAL_URL ?? process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

export const SITE_AGENCY_HEADER = "x-site-agency";

export const UNKNOWN_HOST_PATH = "/dominio-sin-configurar";

export const RESERVED_SUBDOMAINS = ["www", "api", "app", "admin", "cdn", "mail", "static", "smtp", "imap", "ftp", "ns1", "ns2", "sitio", "sitios", "vitrina", "plataforma", "consola", "soporte", "ayuda", "status", "acme", "sites"];

export const PLATFORM_AUTH_PATHS = ["/login", "/mfa", "/salir", "/recuperar", "/restablecer", "/invitacion", "/plataforma"];

const PASSTHROUGH = ["/_next/", "/widget/", UNKNOWN_HOST_PATH];

const PURPOSE_ENTRY: Record<string, string> = { principal: "", reservas: "/tours", blog: "/blog", aventuras: "/aventuras" };

const FOUND_MS = 60_000;

const MISSING_MS = 30_000;

export type HostKind = { kind: "platform" } | { kind: "agency"; subdomain: string } | { kind: "custom"; host: string } | { kind: "unknown"; host: string };

export type SiteRoute = { kind: "rewrite"; path: string; agency: string } | { kind: "redirect"; path: string } | { kind: "platform"; path: string } | { kind: "unknown"; host: string } | null;

export type CustomSite = { subdomain: string; purpose: string };

const cache = new Map<string, { at: number; site: CustomSite | null }>();

function listFrom(value: string | undefined): string[] {
  return (value ?? "").split(",").map((item) => item.trim().toLowerCase()).filter(Boolean);
}

export function platformDomain(): string {
  return (process.env.NEXT_PUBLIC_APP_DOMAIN ?? "localhost").trim().toLowerCase();
}

export function hostRouting(): "all" | "subdomain" | "off" {
  const mode = (process.env.SITE_HOST_ROUTING ?? "").trim().toLowerCase();
  if (mode === "all" || mode === "subdomain" || mode === "off") return mode;
  return platformDomain().includes(".") ? "all" : "subdomain";
}

export function reservedSubdomains(): string[] {
  const configured = listFrom(process.env.SITES_RESERVED_SUBDOMAINS);
  return Array.from(new Set([...(configured.length > 0 ? configured : RESERVED_SUBDOMAINS), "sites"]));
}

export function isReservedSubdomain(label: string): boolean {
  return reservedSubdomains().includes(label.trim().toLowerCase());
}

export function hostname(raw: string | null | undefined): string {
  const first = (raw ?? "").split(",")[0].trim().toLowerCase();
  const bare = first.startsWith("[") ? first.slice(0, first.indexOf("]") + 1) : first.split(":")[0];
  return bare.replace(/\.$/, "");
}

export function classifyHost(raw: string | null | undefined, domain = platformDomain(), extra = listFrom(process.env.PLATFORM_EXTRA_HOSTS)): HostKind {
  const host = hostname(raw);
  if (host === "" || host === domain || extra.includes(host) || !host.includes(".") || host.startsWith("[") || /^\d{1,3}(\.\d{1,3}){3}$/.test(host)) return { kind: "platform" };
  if (domain !== "" && host.endsWith(`.${domain}`)) {
    const label = host.slice(0, -(domain.length + 1));
    if (isReservedSubdomain(label)) return { kind: "platform" };
    return label.includes(".") || !/^[a-z0-9-]{2,40}$/.test(label) ? { kind: "unknown", host } : { kind: "agency", subdomain: label };
  }
  return /^[a-z0-9.-]{4,253}$/.test(host) ? { kind: "custom", host } : { kind: "unknown", host };
}

export function siteRoute(subdomain: string, pathname: string, purpose = "principal"): SiteRoute {
  if (PASSTHROUGH.some((prefix) => pathname === prefix || pathname.startsWith(prefix))) return null;
  if (PLATFORM_AUTH_PATHS.some((path) => pathname === path || pathname.startsWith(`${path}/`))) return { kind: "platform", path: pathname };
  const prefix = `/sitio/${subdomain}`;
  if (pathname === prefix || pathname.startsWith(`${prefix}/`)) return { kind: "redirect", path: pathname.slice(prefix.length) || "/" };
  if (purpose === "portal") return pathname === "/" ? { kind: "redirect", path: "/portal" } : null;
  const path = pathname === "/" ? PURPOSE_ENTRY[purpose] ?? "" : pathname;
  return { kind: "rewrite", path: `${prefix}${path}`, agency: subdomain };
}

export async function resolveCustomHost(host: string, now = Date.now()): Promise<CustomSite | null> {
  const hit = cache.get(host);
  if (hit && now - hit.at < (hit.site ? FOUND_MS : MISSING_MS)) return hit.site;
  let site: CustomSite | null = null;
  try {
    const response = await fetch(`${API_URL}/public/site-host?host=${encodeURIComponent(host)}`, { headers: { Accept: "application/json" }, cache: "no-store" });
    if (!response.ok && response.status !== 404) return hit?.site ?? null;
    const data = response.ok ? (await response.json())?.data : null;
    site = data && typeof data.subdomain === "string" ? { subdomain: data.subdomain, purpose: typeof data.purpose === "string" ? data.purpose : "principal" } : null;
  } catch {
    return hit?.site ?? null;
  }
  if (cache.size > 1000) cache.clear();
  cache.set(host, { at: now, site });
  return site;
}

export function clearHostCache(): void {
  cache.clear();
}

export async function routeForHost(rawHost: string | null, pathname: string): Promise<SiteRoute> {
  const mode = hostRouting();
  const host = classifyHost(rawHost);
  if (mode === "off" || host.kind === "platform" || (host.kind === "custom" && mode !== "all")) return null;
  if (host.kind === "unknown") return PASSTHROUGH.some((prefix) => pathname.startsWith(prefix)) ? null : { kind: "unknown", host: host.host };
  if (host.kind === "agency") return siteRoute(host.subdomain, pathname);
  const site = await resolveCustomHost(host.host);
  if (!site) return PASSTHROUGH.some((prefix) => pathname.startsWith(prefix)) ? null : { kind: "unknown", host: host.host };
  return siteRoute(site.subdomain, pathname, site.purpose);
}

export function platformOrigin(rawHost: string | null, protocol: string): string {
  const first = (rawHost ?? "").split(",")[0].trim();
  const port = first.startsWith("[") ? "" : first.split(":")[1] ?? "";
  return `${protocol.replace(/:$/, "")}://${platformDomain()}${port ? `:${port}` : ""}`;
}
