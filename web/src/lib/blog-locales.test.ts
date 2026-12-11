import { describe, expect, it } from "vitest";
import { blogAlternates, blogLanguages, blogLocale, localizedBlogUrl } from "./blog-locales";

describe("idiomas del blog", () => {
  it("el español es el idioma por defecto y un idioma desconocido cae a él", () => {
    expect(blogLocale("en")).toBe("en");
    expect(blogLocale("fr")).toBe("es");
    expect(blogLocale(undefined)).toBe("es");
  });

  it("solo lista en hreflang los idiomas traducidos, con x-default en español", () => {
    expect(blogLanguages("https://kipu.pe/software/blog/guia", ["es", "pt"])).toEqual({
      "es-PE": "https://kipu.pe/software/blog/guia",
      "pt-BR": "https://kipu.pe/software/blog/guia?lang=pt",
      "x-default": "https://kipu.pe/software/blog/guia",
    });
  });

  it("la canónica apunta al idioma que se lee y vuelve al español si no hay traducción", () => {
    expect(blogAlternates("https://kipu.pe/blog/a", ["es", "en"], "en").canonical).toBe("https://kipu.pe/blog/a?lang=en");
    expect(blogAlternates("https://kipu.pe/blog/a", ["es"], "en").canonical).toBe("https://kipu.pe/blog/a");
    expect(localizedBlogUrl("https://kipu.pe/blog?x=1", "pt")).toBe("https://kipu.pe/blog?x=1&lang=pt");
  });
});
