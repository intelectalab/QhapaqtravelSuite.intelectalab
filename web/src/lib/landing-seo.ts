export const LANDING_LOCALES = ["es-PE"] as const;

export function landingAlternates(url: string): { canonical: string; languages: Record<string, string> } {
  return { canonical: url, languages: { ...Object.fromEntries(LANDING_LOCALES.map((locale) => [locale, url])), "x-default": url } };
}
