import { describe, expect, it } from "vitest";
import { AGENCY_TOKEN, defaultText, TEXT_GROUPS, withTextOverrides } from "@/lib/site-design";
import { SITE_LOCALES, SITE_TEXT } from "@/lib/site-i18n";

const keys = TEXT_GROUPS.flatMap((group) => group.keys.map((item) => item.key));

describe("textos personalizables del sitio", () => {
  it("cada texto editable existe en español e inglés y no se repite", () => {
    expect(new Set(keys).size).toBe(keys.length);
    for (const locale of SITE_LOCALES) {
      for (const key of keys) expect(defaultText(SITE_TEXT[locale], key), `${locale} ${key}`).not.toBe("");
    }
  });

  it("un texto de una página interna reemplaza al de fábrica y pone el nombre de la agencia", () => {
    const t = withTextOverrides(SITE_TEXT.es, { "contact.title": "Escríbele a {agencia}", "about.title": "Somos {agencia}", "listing.kinds.tours.title": "Excursiones" }, "Andes Horizonte");
    expect(t.contact.title).toBe("Escríbele a Andes Horizonte");
    expect(t.about.title("cualquiera")).toBe("Somos Andes Horizonte");
    expect(t.listing.kinds.tours.title).toBe("Excursiones");
    expect(t.listing.kinds.paquetes.title).toBe(SITE_TEXT.es.listing.kinds.paquetes.title);
    expect(defaultText(SITE_TEXT.es, "about.title")).toContain(AGENCY_TOKEN);
  });
});
