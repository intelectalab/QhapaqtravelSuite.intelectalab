import { describe, expect, it } from "vitest";
import { AGENCY_TOKEN, DEFAULT_FOOTER_LINKS, DEFAULT_NAV_LINKS, defaultText, footerPageLabels, isSitePage, newLinkId, resolveSiteLinks, SITE_PAGE_PATHS, TEXT_GROUPS, withTextOverrides, type SiteLink } from "@/lib/site-design";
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

describe("menú y pie con enlaces propios", () => {
  it("de fábrica el menú y el pie muestran los mismos enlaces que antes", () => {
    const menu = resolveSiteLinks(DEFAULT_NAV_LINKS, "es", SITE_TEXT.es.header.links);
    const labels = footerPageLabels(SITE_TEXT.es);
    expect(menu.map((link) => link.path)).toEqual(["/destinos", "/tours?tipo=tours", "/tours?tipo=paquetes", "/tours?tipo=experiencias", "/tours?tipo=traslados", "/ofertas", "/viajes-a-medida", "/contacto"]);
    expect(resolveSiteLinks(DEFAULT_FOOTER_LINKS.explore, "es", labels).map((link) => link.label)).toEqual(["Destinos", "Tours y excursiones", "Paquetes y circuitos", "Experiencias", "Ofertas", "Viajes a medida", "Buscar por fecha"]);
    expect(resolveSiteLinks(DEFAULT_FOOTER_LINKS.help, "en", footerPageLabels(SITE_TEXT.en)).map((link) => link.path)).toEqual(["/cuenta", "/cuenta/mi-reserva", "/legal/cancelacion", "/contacto", "/nosotros", "/blog", "/aventuras", "/libro-reclamaciones"]);
  });

  it("cada página del sitio tiene nombre en el pie en español e inglés", () => {
    for (const locale of SITE_LOCALES) {
      const labels = footerPageLabels(SITE_TEXT[locale]);
      for (const id of Object.keys(SITE_PAGE_PATHS)) expect(labels[id as keyof typeof labels], `${locale} ${id}`).toBeTruthy();
    }
  });

  it("un enlace propio usa su texto por idioma, cae al español y abre afuera solo si es https", () => {
    const links: SiteLink[] = [
      { id: "blog", visible: true },
      { id: "propio-promo", visible: true, label: { es: "Promo de verano", en: "Summer deals" }, href: "/ofertas?tipo=verano" },
      { id: "propio-guia", visible: true, label: { es: "Guía de Cusco", en: "" }, href: "https://guias.example.com" },
      { id: "propio-oculto", visible: false, label: { es: "Oculto", en: "" }, href: "/" },
      { id: "propio-vacio", visible: true, label: { es: "", en: "" }, href: "/" },
      { id: "contact", visible: false },
    ];
    expect(resolveSiteLinks(links, "en", SITE_TEXT.en.header.links)).toEqual([
      { key: "blog", path: "/blog", label: "Blog", external: false },
      { key: "propio-promo", path: "/ofertas?tipo=verano", label: "Summer deals", external: false },
      { key: "propio-guia", path: "https://guias.example.com", label: "Guía de Cusco", external: true },
    ]);
    expect(isSitePage("propio-promo")).toBe(false);
    expect(newLinkId()).toMatch(/^propio-[a-z0-9]{1,24}$/);
  });
});
