import { describe, expect, it } from "vitest";
import { footerPageLabels, withTextOverrides } from "@/lib/site-design";
import { SITE_TEXT } from "@/lib/site-i18n";
import { SITE_PAGES_TEXT } from "@/lib/site-i18n-pages";
import { fillTokens, whyReasons } from "@/lib/site-why";

function shape(value: unknown, path = ""): string[] {
  if (value === null || typeof value !== "object") return [`${path}:${typeof value}`];
  return Object.keys(value as Record<string, unknown>).sort().flatMap((key) => shape((value as Record<string, unknown>)[key], `${path}.${key}`));
}

function strings(value: unknown, path = ""): [string, string][] {
  if (typeof value === "string") return [[path, value]];
  if (value === null || typeof value !== "object") return [];
  return Object.entries(value as Record<string, unknown>).flatMap(([key, item]) => strings(item, `${path}.${key}`));
}

describe("diccionario de las páginas de compra y cuenta", () => {
  it("el inglés tiene las mismas claves que el español", () => {
    expect(shape(SITE_PAGES_TEXT.en)).toEqual(shape(SITE_PAGES_TEXT.es));
  });

  it("ningún texto queda vacío salvo el país sugerido en inglés", () => {
    for (const locale of ["es", "en"] as const) {
      const empty = strings(SITE_PAGES_TEXT[locale]).filter(([, text]) => text.trim() === "").map(([path]) => path);
      expect(empty, locale).toEqual(locale === "en" ? [".tailored.countryDefault"] : []);
    }
  });

  it("las páginas del sitio leen el diccionario según el idioma", () => {
    expect(SITE_TEXT.en.checkout).toBe(SITE_PAGES_TEXT.en.checkout);
    expect(SITE_TEXT.es.account.login.submit).toBe("Ingresar");
    expect(SITE_TEXT.en.account.login.submit).not.toBe("Ingresar");
    expect(SITE_TEXT.en.claims.docTypes.DNI).toBeTruthy();
  });
});

describe("razones de por qué elegirnos", () => {
  const data = { sedes: [{ city: "Cusco", name: "Sede Cusco" }, { city: null, name: "Oficina Lima" }], registry: "Registro Mincetur 123", ruc: "20123456789", reviews: { count: 42, average: 4.8 } };

  it("de fábrica muestra los mismos textos que antes con los datos de la agencia", () => {
    const reasons = whyReasons(SITE_TEXT.es.home, data);
    expect(reasons).toHaveLength(4);
    expect(reasons[1]).toEqual({ title: "Equipo local en 2 sedes", text: "Cusco, Oficina Lima. Te acompañamos antes y durante el viaje." });
    expect(reasons[2].text).toBe("Registro Mincetur 123 · RUC 20123456789");
    expect(reasons[3].text).toBe("4.8 de 5 en 42 opiniones publicadas.");
    expect(whyReasons(SITE_TEXT.en.home, data)[1].title).toBe("Local team in 2 offices");
  });

  it("sin datos no deja separadores sueltos y usa el texto sin opiniones", () => {
    const reasons = whyReasons(SITE_TEXT.es.home, { sedes: [], registry: null, ruc: "20123456789", reviews: { count: 0, average: null } });
    expect(reasons[1].text).toBe("Te acompañamos antes y durante el viaje.");
    expect(reasons[2].text).toBe("RUC 20123456789");
    expect(reasons[3].text).toBe(SITE_TEXT.es.home.reviewsEmpty);
  });

  it("la agencia reescribe una razón y conserva los datos dinámicos", () => {
    const t = withTextOverrides(SITE_TEXT.es, { "home.teamTitle": "Guías propios en {sedes}", "home.reviewsText": "Nota {calificacion} con {opiniones} viajeros" }, "Andes Horizonte");
    const reasons = whyReasons(t.home, data);
    expect(reasons[1].title).toBe("Guías propios en 2 sedes");
    expect(reasons[3].text).toBe("Nota 4.8 con 42 viajeros");
    expect(fillTokens("{desconocido} · · fin", {})).toBe("{desconocido} · fin");
  });
});

describe("nombres de las páginas del pie", () => {
  it("la agencia renombra un enlace del pie sin tocar el menú", () => {
    const t = withTextOverrides(SITE_TEXT.es, { "footer.exploreLinks.tours": "Excursiones de un día", "footer.helpLinks.account": "Mi espacio" }, "Andes Horizonte");
    const labels = footerPageLabels(t);
    expect(labels.tours).toBe("Excursiones de un día");
    expect(labels.account).toBe("Mi espacio");
    expect(t.header.links.tours).toBe(SITE_TEXT.es.header.links.tours);
  });
});
