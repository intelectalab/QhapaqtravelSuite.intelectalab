import { describe, expect, it } from "vitest";
import { documentLang, isPrivateSitePath, localizedSiteUrl, siteAlternates, siteLanguages, sitePathWithin } from "./site-alternates";

describe("idiomas del sitio público", () => {
  it("el español usa la dirección limpia y el inglés agrega lang=en", () => {
    expect(localizedSiteUrl("https://andes.kipu.pe/tours/inca", "es")).toBe("https://andes.kipu.pe/tours/inca");
    expect(localizedSiteUrl("https://andes.kipu.pe/tours/inca", "en")).toBe("https://andes.kipu.pe/tours/inca?lang=en");
    expect(localizedSiteUrl("https://andes.kipu.pe/buscar?q=cusco", "en")).toBe("https://andes.kipu.pe/buscar?q=cusco&lang=en");
  });

  it("cada página declara su hreflang, el de su alternativa y x-default", () => {
    expect(siteLanguages("https://andes.kipu.pe/tours")).toEqual({
      es: "https://andes.kipu.pe/tours",
      en: "https://andes.kipu.pe/tours?lang=en",
      "x-default": "https://andes.kipu.pe/tours",
    });
  });

  it("la versión en inglés es su propia canónica y un artículo solo en español apunta a la española", () => {
    expect(siteAlternates("https://andes.kipu.pe/tours", "en").canonical).toBe("https://andes.kipu.pe/tours?lang=en");
    expect(siteAlternates("https://andes.kipu.pe/tours", "es").canonical).toBe("https://andes.kipu.pe/tours");
    expect(siteAlternates("https://andes.kipu.pe/blog/a", "en", ["es"])).toEqual({ canonical: "https://andes.kipu.pe/blog/a", languages: { es: "https://andes.kipu.pe/blog/a", "x-default": "https://andes.kipu.pe/blog/a" } });
  });

  it("quita el prefijo interno del sitio y reconoce las páginas privadas", () => {
    expect(sitePathWithin("/sitio/andes", "andes")).toBe("");
    expect(sitePathWithin("/sitio/andes/", "andes")).toBe("");
    expect(sitePathWithin("/sitio/andes/tours/inca", "andes")).toBe("/tours/inca");
    expect(isPrivateSitePath("/cuenta/datos")).toBe(true);
    expect(isPrivateSitePath("/checkout")).toBe(true);
    expect(isPrivateSitePath("/tours")).toBe(false);
  });

  it("el idioma del documento sigue al parámetro, luego a la cookie, y no toca el resto de la app", () => {
    expect(documentLang("/sitio/andes/tours", "en", "es")).toBe("en");
    expect(documentLang("/sitio/andes/tours", null, "en")).toBe("en");
    expect(documentLang("/sitio/andes/tours", "fr", undefined)).toBe("es");
    expect(documentLang("/widget/W-1", "en", undefined)).toBe("en");
    expect(documentLang("/widget/W-1", null, "en")).toBeNull();
    expect(documentLang("/reservas", "en", "en")).toBeNull();
  });
});
