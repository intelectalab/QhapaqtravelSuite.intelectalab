import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { contentSecurityPolicy } from "./security-headers";
import { consentSignals, consentWithdrawn, cspSources, googleBoot, googleConfig, parseConsent, tagAllowed, tagAssets, type SiteTag } from "./site-tags";
import { tagDirectives, tagTarget } from "./tag-csp";

beforeEach(() => vi.stubEnv("NEXT_PUBLIC_REVERB_APP_KEY", ""));

afterEach(() => vi.unstubAllEnvs());

const tag = (overrides: Partial<SiteTag>): SiteTag => ({ code: "TAG-0001", provider: "ga4", name: "GA4", measurement_id: "G-AB12CD34", consent_category: "analiticas", placement: "head", config: {}, script_src: null, integrity: null, script_body: null, csp_domains: [], ...overrides });

describe("etiquetas del sitio de la agencia", () => {
  it("SEG-01: sin consentimiento todo queda denegado y solo cargan las necesarias", () => {
    expect(consentSignals(null)).toEqual({ ad_storage: "denied", analytics_storage: "denied", ad_user_data: "denied", ad_personalization: "denied" });
    expect(tagAllowed(tag({ consent_category: "necesarias" }), null)).toBe(true);
    expect(tagAllowed(tag({ consent_category: "analiticas" }), null)).toBe(false);
    expect(tagAllowed(tag({ consent_category: "marketing" }), { analytics: true, marketing: false })).toBe(false);
    expect(googleBoot({ ad_storage: "denied", analytics_storage: "denied", wait_for_update: 500 })).toContain('window.gtag("consent","default",{"ad_storage":"denied","analytics_storage":"denied","wait_for_update":500})');
  });

  it("SEG-01: cada categoría aceptada abre solo sus señales", () => {
    expect(consentSignals({ analytics: true, marketing: false })).toEqual({ ad_storage: "denied", analytics_storage: "granted", ad_user_data: "denied", ad_personalization: "denied" });
    expect(consentSignals({ analytics: false, marketing: true }).ad_storage).toBe("granted");
    expect(tagAllowed(tag({ consent_category: "analiticas" }), { analytics: true, marketing: false })).toBe(true);
  });

  it("al retirar el consentimiento pide recargar solo si ya corre una etiqueta de esa categoría", () => {
    const analytics = tag({ consent_category: "analiticas" });
    const marketing = tag({ code: "TAG-0002", provider: "meta_pixel", consent_category: "marketing" });
    const necessary = tag({ code: "TAG-0003", provider: "script", consent_category: "necesarias" });

    expect(consentWithdrawn([], null)).toBe(false);
    expect(consentWithdrawn([necessary], null)).toBe(false);
    expect(consentWithdrawn([analytics, marketing], { analytics: true, marketing: true })).toBe(false);
    expect(consentWithdrawn([analytics, marketing], { analytics: true, marketing: false })).toBe(true);
    expect(consentWithdrawn([analytics], { analytics: true, marketing: false })).toBe(false);
    expect(consentWithdrawn([analytics, necessary], null)).toBe(true);
  });

  it("lee el consentimiento guardado solo si es de la política vigente", () => {
    const raw = JSON.stringify({ version: "COOK-2026.2", analytics: true, marketing: "si", at: "2026-12-01T10:00:00Z" });

    expect(parseConsent(raw, "COOK-2026.2")).toEqual({ version: "COOK-2026.2", analytics: true, marketing: false, at: "2026-12-01T10:00:00Z" });
    expect(parseConsent(raw, "COOK-2027.1")).toBeNull();
    expect(parseConsent("{roto", "COOK-2026.2")).toBeNull();
  });

  it("arma el script de cada proveedor y respeta el SRI de los scripts propios", () => {
    expect(tagAssets(tag({}))[0].src).toBe("https://www.googletagmanager.com/gtag/js?id=G-AB12CD34");
    expect(tagAssets(tag({ provider: "meta_pixel", measurement_id: "123456789012345" }))[0].src).toBe("https://connect.facebook.net/en_US/fbevents.js");
    expect(tagAssets(tag({ provider: "clarity", measurement_id: "abcd1234ef", placement: "body_fin" }))[0]).toMatchObject({ src: "https://www.clarity.ms/tag/abcd1234ef", target: "body" });
    expect(tagAssets(tag({ provider: "script", script_src: "https://cdn.chat.example/w.js", integrity: "sha384-abc", script_body: "window.chat = true;" }))).toEqual([
      { src: "https://cdn.chat.example/w.js", inline: null, integrity: "sha384-abc", target: "head" },
      { src: null, inline: "window.chat = true;", integrity: null, target: "head" },
    ]);
    expect(tagAssets(tag({ provider: "desconocido" }))).toEqual([]);
  });

  it("GA4 no cuenta la primera visita dos veces: las páginas las envía el sitio", () => {
    expect(googleConfig(tag({}))).toEqual({ send_page_view: false });
    expect(googleConfig(tag({ config: { send_page_view: true, enhanced_conversions: true } }))).toEqual({ send_page_view: false, enhanced_conversions: true });
  });
});

describe("SEG-06: CSP del sitio con las etiquetas activas", () => {
  it("solo mira las páginas del sitio de la agencia", () => {
    expect(tagTarget("/sitio/andes/tours/city-tour")).toEqual({ host: "andes.localhost", path: "/tours/city-tour" });
    expect(tagTarget("/sitio/andes")).toEqual({ host: "andes.localhost", path: "/" });
    expect(tagTarget("/reservas")).toBeNull();
  });

  it("suma los dominios válidos, con comodín, y descarta los demás", () => {
    expect(cspSources(["www.googletagmanager.com", "*.google-analytics.com", "javascript:alert(1)", "sin-punto", "WWW.Clarity.ms"])).toEqual(["https://www.googletagmanager.com", "https://*.google-analytics.com", "https://www.clarity.ms"]);
    expect(tagDirectives([])).toEqual({});

    const policy = contentSecurityPolicy("abc", true, [], false, tagDirectives(["*.google-analytics.com"]));
    expect(policy).toContain("connect-src 'self' https://*.google-analytics.com");
    expect(policy).toContain("'strict-dynamic'");
  });
});
