import "@testing-library/jest-dom/vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { SiteRoute } from "@/lib/site";
import { freeSectionReady, newFreeSection, peruMapPoint, routeOnPeruMap, type SiteFreeSection } from "@/lib/site-design";
import type { SiteLocale } from "@/lib/site-i18n";
import { FreeSection } from "./FreeSections";
import { SiteProvider } from "./SiteContext";

vi.mock("./SiteMoney", () => ({ Referential: () => null }));

afterEach(cleanup);

const humantay: SiteRoute = {
  slug: "laguna-humantay-full-day",
  name: "Laguna Humantay full day",
  stops: [
    { name: "Cusco", lat: -13.5319, lng: -71.9675 },
    { name: "Mollepata", lat: -13.5097, lng: -72.5325 },
    { name: "Laguna Humantay", lat: -13.3876, lng: -72.6058 },
  ],
};

const bolivia: SiteRoute = {
  slug: "puno-la-paz",
  name: "Puno y La Paz",
  stops: [
    { name: "Puno", lat: -15.8402, lng: -70.0219 },
    { name: "Copacabana", lat: null, lng: null },
    { name: "La Paz", lat: -16.4897, lng: -68.1193 },
  ],
};

function show(section: SiteFreeSection, routes: SiteRoute[], locale: SiteLocale = "es") {
  return render(
    <SiteProvider value={{ agencia: "andes", base: "/sitio/andes", name: "Andes", locale, design: null }}>
      <FreeSection section={section} data={{ kinds: [], collections: [], today: [], routes }} />
    </SiteProvider>,
  );
}

describe("sección libre mapa de la ruta", () => {
  it("solo está lista con un producto elegido", () => {
    expect(freeSectionReady(newFreeSection("mapa_rutas"), "es")).toBe(false);
    expect(freeSectionReady({ ...newFreeSection("mapa_rutas"), product: "laguna-humantay-full-day" }, "es")).toBe(true);
  });

  it("dibuja el recorrido sobre el mapa cuando todas las paradas están en el Perú", () => {
    expect(routeOnPeruMap(humantay.stops)).toBe(true);
    const point = peruMapPoint(-13.5319, -71.9675);
    expect(point.x).toBeGreaterThan(0);
    expect(point.y).toBeLessThan(100);

    show({ ...newFreeSection("mapa_rutas", "libre-mapa"), product: humantay.slug }, [humantay]);

    expect(screen.getByTestId("site-route-map")).toBeInTheDocument();
    expect(screen.getByText("Cómo llegar al inicio")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Ver el viaje: Laguna Humantay full day" })).toHaveAttribute("href", "/sitio/andes/tours/laguna-humantay-full-day");
  });

  it("fuera del Perú o sin coordenadas lo muestra como lista con «Cómo llegar» en cada parada", () => {
    expect(routeOnPeruMap(bolivia.stops)).toBe(false);

    show({ ...newFreeSection("mapa_rutas", "libre-mapa"), product: bolivia.slug }, [bolivia], "en");

    expect(screen.queryByTestId("site-route-map")).not.toBeInTheDocument();
    expect(screen.getAllByRole("listitem")).toHaveLength(3);
    expect(screen.getByText("Start")).toBeInTheDocument();
    expect(screen.getByText("3 stops")).toBeInTheDocument();
  });

  it("no se muestra si el producto ya no tiene recorrido publicado", () => {
    show({ ...newFreeSection("mapa_rutas", "libre-mapa"), product: "otro" }, [humantay]);

    expect(screen.queryByTestId("site-free:mapa_rutas")).not.toBeInTheDocument();
  });
});
