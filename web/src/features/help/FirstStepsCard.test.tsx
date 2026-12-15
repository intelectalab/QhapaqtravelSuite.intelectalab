import "@testing-library/jest-dom/vitest";
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { isHelpSignal, type FirstStepsList } from "@/lib/help";
import { FirstStepsCard } from "./FirstStepsCard";
import { useHelpReading } from "./helpSignals";
import { AGENCY_HELP, PLATFORM_HELP } from "@/lib/help";

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

const LIST: FirstStepsList = {
  done: 1,
  total: 3,
  steps: [
    { key: "lead", title: "Registra tu primer lead", hint: "Con su nombre.", href: "/crm/leads/nuevo", help: { slug: "crm-leads", title: "Leads" }, done: true },
    { key: "calificar", title: "Califícalo", hint: "BANT.", href: "/crm/leads", help: { slug: "crm-leads", title: "Leads" }, done: false },
    { key: "cotizar", title: "Arma una cotización", hint: "Con el asistente.", href: "/cotizaciones/nueva", help: null, done: false },
  ],
};

describe("FirstStepsCard", () => {
  it("no se pinta sin lista", () => {
    const { container } = render(<FirstStepsCard list={null} dismiss={vi.fn()} />);
    expect(container).toBeEmptyDOMElement();
  });

  it("muestra el avance, enlaza cada paso pendiente a su pantalla y a su artículo", () => {
    render(<FirstStepsCard list={LIST} dismiss={vi.fn()} />);

    expect(screen.getByText("1 de 3")).toBeInTheDocument();
    expect(screen.getByRole("progressbar")).toHaveAttribute("aria-valuenow", "1");
    expect(screen.getByTestId("first-step:lead")).toHaveAttribute("data-done", "1");
    expect(screen.getByRole("link", { name: /Califícalo/ })).toHaveAttribute("href", "/crm/leads");
    expect(screen.getAllByRole("link", { name: /Cómo se hace/ })).toHaveLength(1);
    expect(screen.getByRole("link", { name: /Cómo se hace/ })).toHaveAttribute("href", "/ayuda/crm-leads");
    expect(screen.queryByRole("link", { name: /Registra tu primer lead/ })).not.toBeInTheDocument();
  });

  it("al descartar desaparece sin ningún mensaje", async () => {
    const dismiss = vi.fn(async () => ({ message: null, done: true }));
    const { container } = render(<FirstStepsCard list={LIST} dismiss={dismiss} />);

    fireEvent.click(screen.getByTestId("first-steps-dismiss"));

    await waitFor(() => expect(container).toBeEmptyDOMElement());
    expect(dismiss).toHaveBeenCalledTimes(1);
  });

  it("si no se pudo descartar, lo dice y la lista sigue", async () => {
    render(<FirstStepsCard list={LIST} dismiss={vi.fn(async () => ({ message: "No pudimos descartar la lista.", done: false }))} />);

    fireEvent.click(screen.getByTestId("first-steps-dismiss"));

    expect(await screen.findByText("No pudimos descartar la lista.")).toBeInTheDocument();
    expect(screen.getByTestId("first-steps")).toBeInTheDocument();
  });
});

describe("señales de la ayuda", () => {
  it("valida la forma de la señal", () => {
    expect(isHelpSignal({ kind: "panel", path: "/crm/leads" })).toBe(true);
    expect(isHelpSignal({ kind: "article", slug: "crm-leads", seconds: 4 })).toBe(true);
    expect(isHelpSignal({ kind: "panel", path: "crm" })).toBe(false);
    expect(isHelpSignal({ kind: "article", slug: "../x", seconds: 4 })).toBe(false);
    expect(isHelpSignal({ kind: "article", slug: "crm-leads", seconds: 1.5 })).toBe(false);
    expect(isHelpSignal({ kind: "otra" })).toBe(false);
    expect(isHelpSignal(null)).toBe(false);
  });

  function Reader({ realm, slug }: { realm: typeof AGENCY_HELP; slug: string }) {
    useHelpReading(realm, slug);
    return null;
  }

  it("al cerrar un artículo envía los segundos de lectura, solo en la agencia", () => {
    vi.useFakeTimers();
    const fetchMock = vi.fn(async () => new Response(null, { status: 204 }));
    vi.stubGlobal("fetch", fetchMock);

    const agency = render(<Reader realm={AGENCY_HELP} slug="crm-leads" />);
    act(() => void vi.advanceTimersByTime(4200));
    agency.unmount();

    const platform = render(<Reader realm={PLATFORM_HELP} slug="crm-leads" />);
    act(() => void vi.advanceTimersByTime(4200));
    platform.unmount();

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(fetchMock).toHaveBeenCalledWith("/ayuda/senal", expect.objectContaining({ method: "POST", keepalive: true, body: JSON.stringify({ kind: "article", slug: "crm-leads", seconds: 4 }) }));
  });

  it("no cuenta un montaje de menos de un segundo", () => {
    vi.useFakeTimers();
    const fetchMock = vi.fn(async () => new Response(null, { status: 204 }));
    vi.stubGlobal("fetch", fetchMock);

    render(<Reader realm={AGENCY_HELP} slug="crm-leads" />).unmount();

    expect(fetchMock).not.toHaveBeenCalled();
  });
});
