import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { SearchResult } from "@/lib/account";

vi.mock("@/app/(backoffice)/cuenta/actions", () => ({ searchEverything: vi.fn() }));
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/crm/leads" }));

const { GlobalSearch } = await import("./GlobalSearch");

afterEach(cleanup);

const RESULT: SearchResult = {
  scope: "tenant",
  message: null,
  items: [
    { type: "lead", type_label: "Lead", code: "LEAD-2026-0012", title: "Leads Ayuda", subtitle: "Cusco", href: "/crm/leads/LEAD-2026-0012" },
    { type: "help", type_label: "Ayuda", code: "Comercial · CRM", title: "Leads", subtitle: "Registra y califica.", href: "/ayuda/crm-leads", here: true },
    { type: "help", type_label: "Ayuda", code: "Ventas", title: "Cotizaciones", subtitle: "Arma y envía.", href: "/ayuda/cotizaciones", here: false },
  ],
};

async function typeQuery(term: string) {
  fireEvent.click(screen.getByTestId("global-search"));
  fireEvent.change(await screen.findByTestId("field:q"), { target: { value: term } });
}

describe("GlobalSearch con ayuda", () => {
  it("envía la pantalla actual, pinta la ayuda después de los registros y marca la de esta pantalla", async () => {
    const search = vi.fn(async () => RESULT);
    render(<GlobalSearch hint="Buscar" search={search} helpCenter="/ayuda" />);

    await typeQuery("leads");

    await waitFor(() => expect(screen.getByTestId("search-result:LEAD-2026-0012")).toBeInTheDocument());
    expect(search).toHaveBeenCalledWith("leads", "/crm/leads");
    const headings = screen.getAllByRole("heading", { level: 3 }).map((heading) => heading.textContent);
    expect(headings).toEqual(["Lead", "Ayuda"]);
    expect(screen.getAllByText("Esta pantalla")).toHaveLength(1);
    expect(screen.getByTestId("search-result:Comercial · CRM")).toHaveTextContent("Esta pantalla");
  });

  it("sin resultados ofrece buscar en el centro de ayuda con lo escrito", async () => {
    render(<GlobalSearch hint="Buscar" search={vi.fn(async () => ({ items: [], scope: "tenant" as const, message: null }))} helpCenter="/ayuda" />);

    await typeQuery("facturar en euros");

    expect(await screen.findByTestId("search-help-center")).toHaveAttribute("href", "/ayuda?q=facturar%20en%20euros");
  });

  it("la consola no ofrece el centro de ayuda de la agencia", async () => {
    render(<GlobalSearch hint="Buscar" search={vi.fn(async () => ({ items: [], scope: "platform" as const, message: null }))} />);

    await typeQuery("nada");

    expect(await screen.findByText("Sin resultados para «nada».")).toBeInTheDocument();
    expect(screen.queryByTestId("search-help-center")).not.toBeInTheDocument();
  });
});
