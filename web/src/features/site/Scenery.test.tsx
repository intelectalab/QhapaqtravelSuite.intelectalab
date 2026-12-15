import "@testing-library/jest-dom/vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { DEFAULT_BRAND, DEFAULT_CARDS, productGridClass, siteLogos, withTextOverrides } from "@/lib/site-design";
import { SITE_TEXT } from "@/lib/site-i18n";
import { Scenery } from "./Scenery";

afterEach(cleanup);

describe("logo y tarjetas del sitio", () => {
  it("usa el logo claro, cae en él si no hay oscuro y respeta el logo antiguo sin diseño", () => {
    expect(siteLogos({ brand: { ...DEFAULT_BRAND, logo_light: "a", logo_dark: "b" } }, "/sitio/andes", null)).toEqual({ light: "/sitio/andes/imagen/a", dark: "/sitio/andes/imagen/b" });
    expect(siteLogos({ brand: { ...DEFAULT_BRAND, logo_light: "a" } }, "", null)).toEqual({ light: "/imagen/a", dark: "/imagen/a" });
    expect(siteLogos(null, "", "https://cdn/logo.png")).toEqual({ light: "https://cdn/logo.png", dark: "https://cdn/logo.png" });
  });

  it("pone tres o cuatro tarjetas por fila en pantallas grandes", () => {
    expect(productGridClass(DEFAULT_CARDS)).toContain("xl:grid-cols-4");
    expect(productGridClass({ ...DEFAULT_CARDS, columns: "3" })).not.toContain("xl:grid-cols-4");
  });

  it("los textos de la tarjeta se pueden cambiar desde el diseño", () => {
    const t = withTextOverrides(SITE_TEXT.es, { "cards.perPerson": "por viajero" }, "Andes");
    expect(t.cards.perPerson).toBe("por viajero");
    expect(t.cards.nextDeparture).toBe(SITE_TEXT.es.cards.nextDeparture);
  });

  it("sin foto muestra la ilustración, el color de la marca o el logo según el ajuste", () => {
    const { container, rerender } = render(<Scenery seed="humantay" label="Laguna" />);
    expect(container.querySelector("svg")).not.toBeNull();

    rerender(<Scenery seed="humantay" label="Laguna" placeholder="color" />);
    expect(container.querySelector("svg")).toBeNull();
    expect((container.firstElementChild as HTMLElement).style.background).toContain("var(--brand)");

    rerender(<Scenery seed="humantay" label="Laguna" placeholder="logo" logo="/imagen/logo" />);
    expect(container.querySelector('[style*="/imagen/logo"]')).not.toBeNull();

    rerender(<Scenery seed="humantay" label="Laguna" placeholder="logo" image={{ url: "/foto.jpg", alt: "Laguna" }} />);
    expect(screen.getByTestId("site-photo")).toBeInTheDocument();
    expect(container.querySelector("svg")).not.toBeNull();
  });

  it("la foto de una tarjeta siempre tiene nombre y la ilustración de reemplazo queda como decoración", () => {
    const { container, rerender } = render(<Scenery seed="inca" photoLabel="Camino Inca" image={{ url: "/foto.jpg", alt: "" }} />);
    expect(screen.getByRole("img")).toHaveAccessibleName("Camino Inca");

    rerender(<Scenery seed="inca" photoLabel="Camino Inca" image={{ url: "/foto.jpg", alt: "Llegada a Machu Picchu al amanecer" }} />);
    expect(screen.getByRole("img")).toHaveAccessibleName("Llegada a Machu Picchu al amanecer");

    rerender(<Scenery seed="inca" photoLabel="Camino Inca" />);
    expect(screen.queryByRole("img")).toBeNull();
    expect(container.querySelector("svg")).toHaveAttribute("aria-hidden");
  });
});
