import { describe, expect, it } from "vitest";
import { DEFAULT_PRODUCT } from "@/lib/brand";
import type { PlansCatalog, PublicPlan } from "@/lib/software";
import { createLandingSite, EMPTY_CONTENT, photoOf, SITE_CATALOG, type SiteContent } from "./site-content";
import { planTokens } from "./tokens";

const addon = (code: string, label: string) => ({ code, label, unit: null, quantity_allowed: false, plans: { starter: { status: "available" as const, price: 45 } } });

const plan = { code: "starter", name: "Starter", rank: 1, price_month: 99, price_year: 990, currency: "PEN", trial_days: 14, saving_percent: 17, rules_total: 20, limits: { users: 3 } } as unknown as PublicPlan;

const catalog: PlansCatalog = {
  currency: "PEN",
  plans: [plan],
  features: [],
  rules: [],
  addons: [addon("custom_domain", "Dominio propio con certificado SSL"), addon("whatsapp_pack", "Paquete de 1 000 mensajes de WhatsApp al mes"), addon("b2b_full", "Canal B2B completo")],
};

const siteWith = (changes: Partial<SiteContent> = {}, plans: PlansCatalog | null = catalog) => createLandingSite({ ...EMPTY_CONTENT, ...changes }, DEFAULT_PRODUCT, planTokens(plans));

describe("contenido de la web pública", () => {
  it("sin nada guardado resuelve cada campo con su contenido original", () => {
    const site = siteWith();
    for (const page of SITE_CATALOG.pages) {
      for (const section of page.sections) {
        const content = site.section(page.key, section.key);
        for (const field of section.fields) {
          if (field.type === "list") expect(content.rows(field.key)).toHaveLength((field.default as unknown[]).length);
          else if (field.type === "photo") expect(content.photo(field.key).src).toMatch(/^\/fotos\//);
          else expect(content.text(field.key)).not.toMatch(/[{}]|undefined/);
        }
      }
    }
  });

  it("usa lo guardado y descarta lo que ya no encaja con el catálogo", () => {
    const site = siteWith({ values: { "inicio.portada.titulo": "Tu agencia,\nen orden", "inicio.portada.etiqueta": 5, "inicio.viaje.pasos": [{ id: "consulta" }] } });
    expect(site.section("inicio", "portada").lines("titulo")).toEqual(["Tu agencia,", "en orden"]);
    expect(site.section("inicio", "portada").text("titulo")).toBe("Tu agencia, en orden");
    expect(site.section("inicio", "portada").text("etiqueta")).toBe("Para agencias de viajes y operadores del Perú");
    expect(site.section("inicio", "viaje").rows("pasos")).toHaveLength(5);
  });

  it("alterna el fondo según el orden visible", () => {
    const keys = SITE_CATALOG.pages.find((page) => page.key === "inicio")!.sections.filter((section) => section.movable).map((section) => section.key);
    expect(siteWith().bands("inicio").map((band) => band.tinted)).toEqual([true, false, true, false, true, false, true, false]);
    const site = siteWith({ order: { inicio: ["preguntas", "destinos"] }, hidden: { inicio: ["mensaje"] } });
    expect(site.bands("inicio").map((band) => band.key)).toEqual(["preguntas", "destinos", ...keys.filter((key) => !["preguntas", "destinos", "mensaje"].includes(key))]);
    expect(site.shows("inicio", "mensaje")).toBe(false);
  });

  it("una foto cambiada o agregada se sirve desde la consola y una borrada vuelve a la original", () => {
    const content = { ...EMPTY_CONTENT, photos: { paracas: { image: "abc", alt: "Paracas real" } }, library: { nueva: { name: "ayacucho", alt: "Ayacucho" } } };
    expect(photoOf(content, "paracas")).toEqual({ src: "/software/blog/imagen/abc", alt: "Paracas real" });
    expect(photoOf(content, "nueva")).toEqual({ src: "/software/blog/imagen/nueva", alt: "Ayacucho" });
    expect(siteWith({ values: { "inicio.portada.foto": "borrada" } }).section("inicio", "portada").photo("foto").src).toBe("/fotos/portada.jpg");
  });

  it("sin planes usa los textos de respaldo y omite las preguntas que dependen de cifras", () => {
    const site = siteWith({}, null);
    expect(site.section("inicio", "portada").text("nota")).toBe("Sin tarjeta para empezar.");
    expect(site.section("inicio", "portada").text("boton")).toBe("Probar gratis");
    expect(site.faq.some((item) => item.question.includes("ahorro"))).toBe(false);
  });

  it("conserva las siglas y los nombres propios de los adicionales", () => {
    const answer = siteWith().faq.find((item) => item.question.includes("adicionales"))?.answer;
    expect(answer).toContain("Dominio propio con certificado SSL, paquete de 1 000 mensajes de WhatsApp al mes y canal B2B completo.");
  });
});
