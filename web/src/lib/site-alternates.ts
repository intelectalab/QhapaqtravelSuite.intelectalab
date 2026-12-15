import { SITE_LOCALES, parseSiteLocale, type SiteLocale } from "@/lib/site-i18n";

export const DOCUMENT_LANG_HEADER = "x-document-lang";

export const SITE_PATH_HEADER = "x-site-path";

export const DEFAULT_SITE_LOCALE: SiteLocale = "es";

export const SITE_PRIVATE_PATHS = ["/carrito", "/checkout", "/confirmacion", "/cuenta", "/mi-viaje", "/vista-previa", "/resena", "/boletin"];

export function localizedSiteUrl(url: string, locale: string): string {
  return locale === DEFAULT_SITE_LOCALE ? url : `${url}${url.includes("?") ? "&" : "?"}lang=${locale}`;
}

export function siteLanguages(url: string, locales: readonly string[] = SITE_LOCALES): Record<string, string> {
  const available = locales.includes(DEFAULT_SITE_LOCALE) ? locales : [DEFAULT_SITE_LOCALE, ...locales];
  return { ...Object.fromEntries(available.map((locale) => [locale, localizedSiteUrl(url, locale)])), "x-default": url };
}

export function siteAlternates(url: string, current: string, locales: readonly string[] = SITE_LOCALES): { canonical: string; languages: Record<string, string> } {
  return { canonical: localizedSiteUrl(url, locales.includes(current) ? current : DEFAULT_SITE_LOCALE), languages: siteLanguages(url, locales) };
}

export function sitePathWithin(pathname: string, agencia: string): string {
  const prefix = `/sitio/${agencia}`;
  const inner = pathname === prefix ? "" : pathname.startsWith(`${prefix}/`) ? pathname.slice(prefix.length) : pathname;
  return inner === "/" ? "" : inner.replace(/\/+$/, "");
}

export function isPrivateSitePath(path: string): boolean {
  return SITE_PRIVATE_PATHS.some((prefix) => path === prefix || path.startsWith(`${prefix}/`));
}

export function documentLang(pathname: string, lang: string | null, cookie: string | undefined): SiteLocale | null {
  const requested = lang && (SITE_LOCALES as string[]).includes(lang) ? parseSiteLocale(lang) : null;
  if (pathname.startsWith("/widget/")) return requested;
  if (!pathname.startsWith("/sitio/")) return null;
  return requested ?? parseSiteLocale(cookie);
}
