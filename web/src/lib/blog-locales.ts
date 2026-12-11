export type BlogLocale = "es" | "en" | "pt";

export const BLOG_LOCALES: Record<BlogLocale, { hreflang: string; label: string; name: string; read: string }> = {
  es: { hreflang: "es-PE", label: "Español", name: "español", read: "Leer en español" },
  en: { hreflang: "en", label: "English", name: "inglés", read: "Read in English" },
  pt: { hreflang: "pt-BR", label: "Português", name: "portugués", read: "Ler em português" },
};

export const TRANSLATABLE: Exclude<BlogLocale, "es">[] = ["en", "pt"];

export function blogLocale(value: unknown): BlogLocale {
  return typeof value === "string" && value in BLOG_LOCALES ? (value as BlogLocale) : "es";
}

export function localizedBlogUrl(url: string, locale: BlogLocale): string {
  return locale === "es" ? url : `${url}${url.includes("?") ? "&" : "?"}lang=${locale}`;
}

export function blogLanguages(url: string, locales: readonly BlogLocale[] = ["es"]): Record<string, string> {
  const available = locales.includes("es") ? locales : (["es", ...locales] as BlogLocale[]);
  return { ...Object.fromEntries(available.map((locale) => [BLOG_LOCALES[locale].hreflang, localizedBlogUrl(url, locale)])), "x-default": url };
}

export function blogAlternates(url: string, locales: readonly BlogLocale[] = ["es"], current: BlogLocale = "es"): { canonical: string; languages: Record<string, string> } {
  return { canonical: localizedBlogUrl(url, locales.includes(current) ? current : "es"), languages: blogLanguages(url, locales) };
}
