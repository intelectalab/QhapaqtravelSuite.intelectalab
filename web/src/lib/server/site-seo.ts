import { headers } from "next/headers";
import { SITE_PATH_HEADER, isPrivateSitePath, localizedSiteUrl, siteAlternates, sitePathWithin } from "@/lib/site-alternates";
import { SITE_LOCALES } from "@/lib/site-i18n";
import { siteBase } from "@/lib/server/site";

export { SITE_PRIVATE_PATHS } from "@/lib/site-alternates";

export async function siteOrigin(agencia: string): Promise<string> {
  const store = await headers();
  const host = store.get("x-forwarded-host") ?? store.get("host") ?? "localhost";
  const proto = store.get("x-forwarded-proto") ?? (host.startsWith("localhost") || host.includes(".localhost") ? "http" : "https");
  return `${proto}://${host}${await siteBase(agencia)}`;
}

export function alternates(url: string, locales: readonly string[] = SITE_LOCALES): { locale: string; href: string }[] {
  return [...locales.map((locale) => ({ locale, href: localizedSiteUrl(url, locale) })), { locale: "x-default", href: url }];
}

export async function pageAlternates(agencia: string, locale: string, locales: readonly string[] = SITE_LOCALES): Promise<{ canonical: string; languages: Record<string, string> } | undefined> {
  const pathname = (await headers()).get(SITE_PATH_HEADER);
  if (pathname === null) return undefined;
  const path = sitePathWithin(pathname, agencia);
  if (isPrivateSitePath(path)) return undefined;
  return siteAlternates(`${await siteOrigin(agencia)}${path}`, locale, locales);
}

const escapeXml = (value: string) => value.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");

export function sitemapXml(entries: { url: string; lastmod?: string | null; priority?: number; locales?: readonly string[] }[]): string {
  const body = entries
    .map((entry) => {
      const links = alternates(entry.url, entry.locales).map((alt) => `    <xhtml:link rel="alternate" hreflang="${alt.locale}" href="${escapeXml(alt.href)}"/>`).join("\n");
      const lastmod = entry.lastmod ? `\n    <lastmod>${entry.lastmod.slice(0, 10)}</lastmod>` : "";
      const priority = entry.priority !== undefined ? `\n    <priority>${entry.priority.toFixed(1)}</priority>` : "";
      return `  <url>\n    <loc>${escapeXml(entry.url)}</loc>${lastmod}${priority}\n${links}\n  </url>`;
    })
    .join("\n");
  return `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">\n${body}\n</urlset>\n`;
}

export function jsonLd(data: Record<string, unknown> | Record<string, unknown>[]): string {
  return JSON.stringify(data).replace(/</g, "\\u003c");
}
