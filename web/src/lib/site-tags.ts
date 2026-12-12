import type { ConsentCategory } from "@/lib/tracking";

export interface SiteConsent {
  version: string;
  analytics: boolean;
  marketing: boolean;
  at: string;
}

export interface SiteTag {
  code: string;
  provider: string;
  name: string;
  measurement_id: string | null;
  consent_category: ConsentCategory;
  placement: string;
  config: Record<string, unknown>;
  script_src: string | null;
  integrity: string | null;
  script_body: string | null;
  csp_domains: string[];
}

export interface SiteTagsPayload {
  policy_version: string;
  consent_defaults: Record<string, string | number>;
  checkout: boolean;
  tags: SiteTag[];
  csp_domains: string[];
}

export type ConsentSignal = "granted" | "denied";

export interface TagAsset {
  src: string | null;
  inline: string | null;
  integrity: string | null;
  target: "head" | "body";
}

export const GOOGLE_PROVIDERS = ["ga4", "google_ads"];

export function parseConsent(raw: string | null, version: string): SiteConsent | null {
  if (!raw) return null;
  try {
    const value = JSON.parse(raw) as Partial<SiteConsent>;
    return value.version === version ? { version: value.version, analytics: value.analytics === true, marketing: value.marketing === true, at: String(value.at ?? "") } : null;
  } catch {
    return null;
  }
}

export function tagAllowed(tag: Pick<SiteTag, "consent_category">, consent: Pick<SiteConsent, "analytics" | "marketing"> | null): boolean {
  if (tag.consent_category === "necesarias") return true;
  if (!consent) return false;
  return tag.consent_category === "analiticas" ? consent.analytics : consent.marketing;
}

export function consentWithdrawn(loaded: Iterable<Pick<SiteTag, "consent_category">>, consent: Pick<SiteConsent, "analytics" | "marketing"> | null): boolean {
  for (const tag of loaded) if (!tagAllowed(tag, consent)) return true;
  return false;
}

export function consentSignals(consent: Pick<SiteConsent, "analytics" | "marketing"> | null): Record<"ad_storage" | "analytics_storage" | "ad_user_data" | "ad_personalization", ConsentSignal> {
  const analytics: ConsentSignal = consent?.analytics ? "granted" : "denied";
  const marketing: ConsentSignal = consent?.marketing ? "granted" : "denied";
  return { ad_storage: marketing, analytics_storage: analytics, ad_user_data: marketing, ad_personalization: marketing };
}

export function googleConfig(tag: Pick<SiteTag, "config">): Record<string, unknown> {
  return { ...tag.config, send_page_view: false };
}

export function tagAssets(tag: SiteTag): TagAsset[] {
  const id = encodeURIComponent(tag.measurement_id ?? "");
  const target: TagAsset["target"] = tag.placement.startsWith("body") ? "body" : "head";
  const external = (src: string, integrity: string | null = null): TagAsset => ({ src, inline: null, integrity, target });
  switch (tag.provider) {
    case "ga4":
    case "google_ads":
      return [external(`https://www.googletagmanager.com/gtag/js?id=${id}`)];
    case "gtm":
      return [external(`https://www.googletagmanager.com/gtm.js?id=${id}`)];
    case "meta_pixel":
      return [external("https://connect.facebook.net/en_US/fbevents.js")];
    case "tiktok":
      return [external(`https://analytics.tiktok.com/i18n/pixel/events.js?sdkid=${id}&lib=ttq`)];
    case "clarity":
      return [external(`https://www.clarity.ms/tag/${id}`)];
    case "linkedin":
      return [external("https://snap.licdn.com/li.lms-analytics/insight.min.js")];
    case "script":
      return [...(tag.script_src ? [external(tag.script_src, tag.integrity)] : []), ...(tag.script_body ? [{ src: null, inline: tag.script_body, integrity: null, target }] : [])];
    default:
      return [];
  }
}

export function googleBoot(defaults: Record<string, string | number>): string {
  return `window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){window.dataLayer.push(arguments);};window.gtag("consent","default",${JSON.stringify(defaults)});window.gtag("js",new Date());`;
}

export function cspSources(domains: string[]): string[] {
  return [...new Set(domains.map((domain) => domain.trim().toLowerCase()).filter((domain) => /^(\*\.)?[a-z0-9-]+(\.[a-z0-9-]+)+$/.test(domain)).map((domain) => `https://${domain}`))];
}
