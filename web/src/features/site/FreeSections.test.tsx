import "@testing-library/jest-dom/vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { freeSectionLabel, freeSectionLink, freeSectionReady, insidePeruMap, isFreeSection, localized, mapsHref, newFreeSection, newFreeSectionId, type SiteFreeSection } from "@/lib/site-design";
import type { SiteLocale } from "@/lib/site-i18n";
import { FreeSection } from "./FreeSections";
import { SiteProvider } from "./SiteContext";

vi.mock("./SiteMoney", () => ({ Referential: () => null }));

afterEach(cleanup);

function show(section: SiteFreeSection, locale: SiteLocale = "es") {
  return render(
    <SiteProvider value={{ agencia: "andes", base: "/sitio/andes", name: "Andes", locale, design: null }}>
      <FreeSection section={section} />
    </SiteProvider>,
  );
}

describe("secciones libres de la portada", () => {
  it("nacen con un identificador válido y con textos de partida según el tipo", () => {
    expect(newFreeSectionId()).toMatch(/^libre-[a-z0-9]{1,24}$/);
    expect(newFreeSection("llamada", "libre-a")).toMatchObject({ id: "libre-a", type: "llamada", visible: true, cta_href: "/viajes-a-medida", tone: "menu" });
    expect(newFreeSection("testimonios").items).toHaveLength(1);
    expect(isFreeSection(newFreeSection("ubicacion"))).toBe(true);
    expect(isFreeSection({ id: "offers", visible: true })).toBe(false);
  });

  it("el inglés cae en el español cuando la agencia no lo escribió", () => {
    expect(localized({ es: "Hola", en: "" }, "en")).toBe("Hola");
    expect(localized({ es: "Hola", en: "Hello" }, "en")).toBe("Hello");
    expect(freeSectionLink({ ...newFreeSection("llamada"), cta_label: { es: "Cotizar", en: "" }, cta_href: "https://wa.me/51984" }, "en")).toEqual({ key: expect.stringMatching(/^libre-/), path: "https://wa.me/51984", label: "Cotizar", external: true });
    expect(freeSectionLink({ ...newFreeSection("texto_imagen"), cta_href: "" }, "es")).toBeNull();
  });

  it("solo se muestra si tiene lo mínimo y el nombre en la lista usa el título o los viajeros", () => {
    const testimonials = { ...newFreeSection("testimonios"), items: [{ quote: { es: "Genial", en: "" }, name: "Ana", origin: { es: "", en: "" } }] };
    expect(freeSectionReady(newFreeSection("texto_imagen"), "es")).toBe(false);
    expect(freeSectionReady(newFreeSection("testimonios"), "es")).toBe(false);
    expect(freeSectionReady(testimonials, "en")).toBe(true);
    expect(freeSectionReady({ ...newFreeSection("ubicacion"), address: "Plateros 345" }, "es")).toBe(true);
    expect(freeSectionLabel(testimonials, "Testimonios")).toBe("Testimonios: Ana");
    expect(freeSectionLabel(newFreeSection("llamada"), "Llamada a la acción")).toBe("¿Listo para tu próximo viaje?");
  });

  it("el mapa abre el punto exacto o, sin coordenadas, la dirección", () => {
    expect(mapsHref({ address: "Plateros 345", lat: -13.5164, lng: -71.9785 })).toBe("https://www.google.com/maps/search/?api=1&query=-13.5164%2C-71.9785");
    expect(mapsHref({ address: "Plateros 345, Cusco", lat: null, lng: null })).toBe("https://www.google.com/maps/search/?api=1&query=Plateros%20345%2C%20Cusco");
  });

  it("texto con imagen pone la imagen del lado elegido y el botón lleva a la página del sitio", () => {
    show({ ...newFreeSection("texto_imagen"), image_id: "img-1", image_side: "derecha", body: { es: "Guías locales.", en: "" }, cta_label: { es: "Conócenos", en: "Meet us" }, cta_href: "/nosotros" }, "en");
    expect(screen.getByRole("heading", { name: "Who we are" })).toBeInTheDocument();
    expect(screen.getByText("Guías locales.")).toBeInTheDocument();
    expect(screen.getByRole("img", { name: "Who we are" }).style.backgroundImage).toContain("/sitio/andes/imagen/img-1");
    expect(screen.getByRole("img", { name: "Who we are" }).parentElement).toHaveClass("lg:order-2");
    expect(screen.getByRole("link", { name: /Meet us/ })).toHaveAttribute("href", "/sitio/andes/nosotros");
  });

  it("testimonios muestran frase, nombre, origen e iniciales, y omiten los incompletos", () => {
    show({ ...newFreeSection("testimonios"), items: [{ quote: { es: "Todo perfecto.", en: "All perfect." }, name: "Ana Torres", origin: { es: "Lima, Perú", en: "Lima, Peru" } }, { quote: { es: "", en: "" }, name: "Luis", origin: { es: "", en: "" } }] }, "en");
    expect(screen.getByRole("heading", { name: "What our travelers say" })).toBeInTheDocument();
    expect(screen.getByText("All perfect.")).toBeInTheDocument();
    expect(screen.getByText("Lima, Peru")).toBeInTheDocument();
    expect(screen.getByText("AT")).toBeInTheDocument();
    expect(screen.queryByText("Luis")).toBeNull();
  });

  it("la franja usa el color elegido y un enlace externo se abre en otra pestaña", () => {
    show({ ...newFreeSection("llamada"), tone: "acento", cta_href: "https://wa.me/51984000000" });
    expect(screen.getByTestId("site-free:llamada")).toHaveClass("bg-[var(--site-accent)]");
    expect(screen.getByRole("link", { name: /Cotizar mi viaje/ })).toHaveAttribute("target", "_blank");
  });

  it("la ubicación dibuja el punto solo con coordenadas y siempre ofrece cómo llegar", () => {
    const { rerender } = show({ ...newFreeSection("ubicacion"), address: "Calle Plateros 345, Cusco", lat: -13.5164, lng: -71.9785 });
    expect(screen.getByText("Calle Plateros 345, Cusco")).toBeInTheDocument();
    expect(screen.getByText(/13\.52° S/)).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Cómo llegar/ })).toHaveAttribute("href", expect.stringContaining("query=-13.5164%2C-71.9785"));
    rerender(
      <SiteProvider value={{ agencia: "andes", base: "/sitio/andes", name: "Andes", locale: "es", design: null }}>
        <FreeSection section={{ ...newFreeSection("ubicacion"), address: "Calle Plateros 345, Cusco" }} />
      </SiteProvider>,
    );
    expect(screen.queryByText(/° S/)).toBeNull();
  });

  it("una ubicación fuera del Perú no dibuja el mapa: muestra la dirección, el punto y cómo llegar", () => {
    show({ ...newFreeSection("ubicacion"), address: "Calle Gran Vía 1, Madrid", lat: 40.42, lng: -3.7 });
    expect(insidePeruMap(40.42, -3.7)).toBe(false);
    expect(insidePeruMap(-13.5, -72)).toBe(true);
    expect(screen.getByText("40.42° N · 3.70° O")).toBeInTheDocument();
    expect(screen.queryByRole("figure")).toBeNull();
    expect(screen.getByRole("link", { name: /Cómo llegar/ })).toHaveAttribute("href", expect.stringContaining("query=40.42%2C-3.7"));
  });

  it("servicios, colección y salidas de hoy leen los datos reales y se ocultan sin datos", () => {
    const home = {
      kinds: [{ kind: "tours", count: 3, from: { amount: 120, currency: "PEN" }, image: null }],
      collections: [{ category: "Cultural", count: 1, items: [] }],
      today: [],
    };
    render(
      <SiteProvider value={{ agencia: "andes", base: "/sitio/andes", name: "Andes", locale: "en", design: null }}>
        <FreeSection section={newFreeSection("servicios")} data={home} />
        <FreeSection section={{ ...newFreeSection("colecciones"), category: "Cultural" }} data={home} />
        <FreeSection section={newFreeSection("horarios_hoy")} data={home} />
      </SiteProvider>,
    );
    expect(screen.getByTestId("site-free:servicios")).toBeInTheDocument();
    expect(screen.getByText("3 options available")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Tours/ })).toHaveAttribute("href", "/sitio/andes/tours?tipo=tours");
    expect(screen.queryByTestId("site-free:colecciones")).toBeNull();
    expect(screen.queryByTestId("site-free:horarios_hoy")).toBeNull();
    expect(freeSectionReady({ ...newFreeSection("colecciones"), category: "" }, "es")).toBe(false);
  });

  it("prensa, clientes y casos muestran lo que escribe la agencia, con enlace externo y en su idioma", () => {
    const item = { quote: { es: "La mejor agencia", en: "The best agency" }, name: "El Comercio", origin: { es: "Marzo", en: "March" }, href: "https://elcomercio.pe/nota", image_id: null };
    render(
      <SiteProvider value={{ agencia: "andes", base: "/sitio/andes", name: "Andes", locale: "en", design: null }}>
        <FreeSection section={{ ...newFreeSection("prensa"), title: { es: "", en: "" }, items: [item] }} />
        <FreeSection section={{ ...newFreeSection("clientes"), items: [{ ...item, name: "Minera Andina", href: "https://minera.pe" }, { ...item, name: "" }] }} />
        <FreeSection section={{ ...newFreeSection("casos"), items: [{ ...item, name: "Colegio San Andrés", href: "" }] }} />
      </SiteProvider>,
    );
    expect(screen.getByRole("heading", { name: "In the press" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Read the article/ })).toHaveAttribute("target", "_blank");
    expect(screen.getByRole("link", { name: /Minera Andina/ })).toHaveAttribute("href", "https://minera.pe");
    expect(screen.getAllByRole("listitem")).toHaveLength(1);
    expect(screen.getByText("Colegio San Andrés")).toBeInTheDocument();
    expect(freeSectionLabel({ ...newFreeSection("clientes"), title: { es: "", en: "" }, items: [{ ...item, name: "Minera Andina" }] }, "Clientes")).toBe("Clientes: Minera Andina");
  });
});
