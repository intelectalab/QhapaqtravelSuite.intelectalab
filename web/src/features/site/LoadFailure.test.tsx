import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { SiteProvider } from "./SiteContext";

const refresh = vi.fn();
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh }) }));

import { CartUnavailable, SiteLoadError } from "./LoadFailure";

describe("fallas de carga del sitio", () => {
  afterEach(() => {
    cleanup();
    document.cookie = "qts_site_locale=; max-age=0";
  });

  it("el carrito que no carga avisa que sigue guardado y vuelve a pedirlo", () => {
    render(<CartUnavailable />);
    expect(screen.getByRole("alert").textContent).toContain("sigue guardado");
    fireEvent.click(screen.getByTestId("site-retry"));
    expect(refresh).toHaveBeenCalledOnce();
  });

  it("la página de error reintenta y respeta el idioma guardado aunque falte el sitio", () => {
    document.cookie = "qts_site_locale=en";
    const retry = vi.fn();
    render(<SiteLoadError retry={retry} />);
    expect(screen.getByRole("alert").textContent).toContain("We could not load this page");
    expect(screen.queryByRole("link")).toBeNull();
    fireEvent.click(screen.getByTestId("site-retry"));
    expect(retry).toHaveBeenCalledOnce();
  });

  it("dentro del sitio ofrece volver al inicio", () => {
    render(
      <SiteProvider value={{ agencia: "andes", base: "/sitio/andes", name: "Andes", locale: "es", design: null }}>
        <SiteLoadError retry={vi.fn()} />
      </SiteProvider>,
    );
    expect(screen.getByRole("link").getAttribute("href")).toBe("/sitio/andes");
  });
});
