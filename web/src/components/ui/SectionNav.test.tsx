import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import type { MouseEvent, ReactNode } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { SectionLayout, SectionNav, type SectionNavGroup } from "./SectionNav";
import { TabbedCard } from "./RouteTabs";

vi.mock("next/navigation", () => ({ useRouter: () => ({ replace: vi.fn() }), usePathname: () => "/catalogo/tarifas" }));

vi.mock("next/link", () => ({
  default: ({ href, onClick, children, className, "aria-current": current, "data-testid": testId }: { href: string; onClick?: (event: MouseEvent<HTMLAnchorElement>) => void; children: ReactNode; className?: string; "aria-current"?: "page"; "data-testid"?: string }) => (
    <a
      href={href}
      className={className}
      aria-current={current}
      data-testid={testId}
      onClick={(event) => {
        onClick?.(event);
        event.preventDefault();
      }}
    >
      {children}
    </a>
  ),
}));

afterEach(cleanup);

const groups: SectionNavGroup[] = [{ title: "Producto", items: [{ id: "resumen", label: "Resumen", href: "?seccion=resumen" }, { id: "tarifas", label: "Tarifas", href: "?seccion=tarifas" }] }];

const ficha = (active: string) => (
  <SectionLayout nav={<SectionNav label="Secciones del producto" groups={groups} active={active} testId="product-sections" />}>
    <p>Contenido</p>
  </SectionLayout>
);

describe("SectionNav", () => {
  it("marca la sección elegida al instante y avisa que está cargando hasta que llega", () => {
    const { rerender } = render(ficha("resumen"));
    const nav = screen.getByTestId("product-sections");
    const tarifas = screen.getByTestId("product-sections:tarifas");

    fireEvent.click(tarifas);
    expect(tarifas).toHaveAttribute("aria-current", "page");
    expect(screen.getByTestId("product-sections:resumen")).not.toHaveAttribute("aria-current");
    expect(nav).toHaveAttribute("aria-busy", "true");

    rerender(ficha("tarifas"));
    expect(nav).not.toHaveAttribute("aria-busy");
    expect(tarifas).toHaveAttribute("aria-current", "page");
  });

  it("no cambia nada si la sección se abre en otra pestaña del navegador", () => {
    render(ficha("resumen"));
    fireEvent.click(screen.getByTestId("product-sections:tarifas"), { ctrlKey: true });
    expect(screen.getByTestId("product-sections:resumen")).toHaveAttribute("aria-current", "page");
    expect(screen.getByTestId("product-sections")).not.toHaveAttribute("aria-busy");
  });
});

describe("TabbedCard", () => {
  it("marca la pestaña elegida mientras carga la siguiente", () => {
    render(
      <TabbedCard tabs={[{ href: "/catalogo/tarifas", label: "Tarifas" }, { href: "/catalogo/tarifas/temporadas", label: "Temporadas" }]}>
        <p>Contenido</p>
      </TabbedCard>,
    );
    const temporadas = screen.getByRole("link", { name: "Temporadas" });
    fireEvent.click(temporadas);
    expect(temporadas).toHaveAttribute("aria-current", "page");
    expect(screen.getByRole("navigation", { name: "Secciones" })).toHaveAttribute("aria-busy", "true");
  });
});
