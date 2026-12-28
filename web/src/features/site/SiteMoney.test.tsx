import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const setSiteCurrency = vi.fn(async (...args: unknown[]) => void args);
const track = vi.fn();
let selected: string | null = null;
let local: string | undefined;
vi.mock("@/app/(sitio)/sitio/[agencia]/actions", () => ({ setSiteCurrency: (...args: unknown[]) => setSiteCurrency(...args) }));
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn() }) }));
vi.mock("./SiteContext", () => ({
  useSite: () => ({ agencia: "andes", currency: { currencies: [{ code: "PEN", name: "Sol", rate: 1 }, { code: "USD", name: "Dólar", rate: 3.75 }], margin_pct: 2, selected, local }, t: { header: { currency: "Moneda" } } }),
}));
vi.mock("@/lib/site-analytics", () => ({ trackSiteEvent: (...args: unknown[]) => track(...args) }));

import { CurrencySwitch, useMoney } from "./SiteMoney";

describe("CurrencySwitch", () => {
  afterEach(cleanup);

  beforeEach(() => {
    setSiteCurrency.mockClear();
    track.mockClear();
  });

  it("guarda la moneda marcada por defecto si el cliente aún no eligió ninguna", async () => {
    selected = null;
    render(<CurrencySwitch />);
    fireEvent.click(screen.getByTestId("site-currency:PEN"));
    await waitFor(() => expect(setSiteCurrency).toHaveBeenCalledWith("andes", "PEN"));
    expect(track).not.toHaveBeenCalled();
  });

  it("no repite el cambio si la moneda ya está elegida y registra el cambio real", async () => {
    selected = "USD";
    render(<CurrencySwitch />);
    fireEvent.click(screen.getByTestId("site-currency:USD"));
    expect(setSiteCurrency).not.toHaveBeenCalled();
    fireEvent.click(screen.getByTestId("site-currency:PEN"));
    await waitFor(() => expect(setSiteCurrency).toHaveBeenCalledWith("andes", "PEN"));
    expect(track).toHaveBeenCalledWith("select_currency", { currency: "PEN", previous: "USD" });
  });
});

function Price() {
  return <p data-testid="price">{useMoney()(100, "USD").replace(/\s/g, " ")}</p>;
}

describe("useMoney", () => {
  afterEach(cleanup);

  it("convierte con el margen solo donde los precios van en la moneda elegida", () => {
    selected = "PEN";
    local = undefined;
    render(<Price />);
    expect(screen.getByTestId("price").textContent).toContain("US$");
    cleanup();
    local = "PEN";
    render(<Price />);
    expect(screen.getByTestId("price").textContent).toMatch(/S\/ 382[.,]50/);
  });
});
