import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { AGENCY_HELP, type HelpAnswer } from "@/lib/help";
import { HelpAssistantTab, HelpPanelTabs } from "./HelpAssistantTab";

const SOURCE = {
  slug: "cotizaciones",
  audience: "agency" as const,
  module: "Comercial",
  screen: "/cotizaciones",
  title: "Cotizaciones",
  summary: "Arma, envía y sigue las cotizaciones.",
  roles: [],
  steps_count: 3,
  faqs_count: 2,
  status: "published" as const,
  origin: "kipucontrol" as const,
  origin_label: "Versión del producto",
  sort_order: 1,
  updated_at: "2026-12-15T10:00:00Z",
};

function stubAnswer(answer: HelpAnswer) {
  const fetchMock = vi.fn(async () => new Response(JSON.stringify({ data: answer }), { status: 200, headers: { "content-type": "application/json" } }));
  vi.stubGlobal("fetch", fetchMock);
  return fetchMock;
}

function ask(question: string) {
  fireEvent.change(screen.getByTestId("field:question"), { target: { value: question } });
  fireEvent.click(screen.getByTestId("help-assistant-ask"));
}

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe("pestaña Preguntar del panel de ayuda", () => {
  it("no llama al asistente hasta que la persona pregunta", () => {
    const fetchMock = stubAnswer({ answered: true, answer: "x", sources: [], message: null, support_path: "/ayuda", remaining_today: 19 });
    render(<HelpAssistantTab status={{ enabled: true, daily_limit: 20, remaining_today: 20 }} path="/cotizaciones" realm={AGENCY_HELP} close={() => {}} />);

    expect(fetchMock).not.toHaveBeenCalled();
    expect(screen.getByText("Te quedan 20 preguntas hoy")).toBeInTheDocument();
  });

  it("muestra la respuesta, el artículo citado y el saldo del día", async () => {
    const fetchMock = stubAnswer({ answered: true, answer: "Pulsa Enviar en la ficha de la cotización.", sources: [SOURCE], message: null, support_path: "/ayuda", remaining_today: 19 });
    render(<HelpAssistantTab status={{ enabled: true, daily_limit: 20, remaining_today: 20 }} path="/cotizaciones" realm={AGENCY_HELP} close={() => {}} />);

    ask("¿Cómo envío una cotización?");

    await waitFor(() => expect(screen.getByTestId("help-assistant-answer")).toHaveTextContent("Pulsa Enviar en la ficha de la cotización."));
    expect(fetchMock).toHaveBeenCalledWith("/ayuda/preguntar", expect.objectContaining({ method: "POST", body: JSON.stringify({ question: "¿Cómo envío una cotización?", path: "/cotizaciones" }) }));
    expect(screen.getByRole("link", { name: /Cotizaciones/ })).toHaveAttribute("href", "/ayuda/cotizaciones");
    expect(screen.getByText("Te quedan 19 preguntas hoy")).toBeInTheDocument();
  });

  it("si la ayuda no lo cubre lo dice y ofrece el centro de ayuda", async () => {
    stubAnswer({ answered: false, answer: "", sources: [], message: "Esto no está documentado en la ayuda de tu agencia.", support_path: "/ayuda", remaining_today: 20 });
    render(<HelpAssistantTab status={{ enabled: true, daily_limit: 20, remaining_today: 20 }} path="/cotizaciones" realm={AGENCY_HELP} close={() => {}} />);

    ask("¿Dónde está el teletransportador?");

    await waitFor(() => expect(screen.getByTestId("help-assistant-unknown")).toHaveTextContent("No está documentado"));
    expect(screen.getByRole("link", { name: /Ir al centro de ayuda/ })).toHaveAttribute("href", "/ayuda");
  });

  it("sin preguntas del día desactiva la caja", () => {
    stubAnswer({ answered: true, answer: "x", sources: [], message: null, support_path: "/ayuda", remaining_today: 0 });
    render(<HelpAssistantTab status={{ enabled: true, daily_limit: 20, remaining_today: 0 }} path="/" realm={AGENCY_HELP} close={() => {}} />);

    expect(screen.getByTestId("field:question")).toBeDisabled();
    expect(screen.getByText("Ya usaste tus preguntas de hoy")).toBeInTheDocument();
  });

  it("las pestañas marcan la activa", () => {
    const change = vi.fn();
    render(<HelpPanelTabs active="pantalla" onChange={change} />);

    expect(screen.getByTestId("help-tab:pantalla")).toHaveAttribute("aria-selected", "true");
    fireEvent.click(screen.getByTestId("help-tab:preguntar"));
    expect(change).toHaveBeenCalledWith("preguntar");
  });
});
