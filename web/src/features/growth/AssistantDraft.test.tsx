import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { AiRequest } from "@/lib/growth";
import { DraftBody, draftSummary } from "./AssistantDraft";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));
vi.mock("@/app/(backoffice)/asistente/actions", () => ({ askAssistant: vi.fn(), assistantStep: vi.fn() }));

const { RequestCard, usagePct } = await import("./AssistantBoard");

afterEach(cleanup);

const product = { code: "CUS-MAPI-2D", name: "Machu Picchu 2D/1N", destination: "Cusco", duration: { value: 2, unit: "días" }, price_from: { amount: "850.00", currency: "USD" } };

const itinerary: AiRequest = {
  id: "r1",
  kind: "itinerary",
  kind_label: "Itinerario",
  status: "completed",
  prompt: "Pareja, 4 días en Cusco",
  source: null,
  text: "Borrador del asistente · Cusco 4 días",
  tokens_in: 3000,
  tokens_out: 550,
  cost_usd: "0.0055",
  error: null,
  created_at: "2026-12-03T05:08:00Z",
  applied_at: null,
  draft: {
    title: "Cusco 4 días para pareja",
    days: [
      { day: 1, title: "Llegada y aclimatación", detail: "Traslado al hotel y paseo suave.", product_code: null },
      { day: 2, title: "Machu Picchu", detail: "Tren a Aguas Calientes.", product_code: "CUS-MAPI-2D" },
    ],
    pending: ["¿Categoría de hotel?", "¿Horario del vuelo?"],
    notes: "Revisar disponibilidad en mayo.",
    products: { "CUS-MAPI-2D": product },
  },
};

const quote: AiRequest = {
  ...itinerary,
  id: "r2",
  kind: "quote_draft",
  kind_label: "Borrador de cotización",
  source: { type: "quote", label: "Cotización", code: "COT-2026-00191" },
  draft: { title: "Noche extra en Aguas Calientes", pax: 3, items: [{ product_code: "CUS-MAPI-2D", name: "Machu Picchu 2D/1N", quantity: 3 }], pending: [], notes: "", products: { "CUS-MAPI-2D": product } },
};

describe("borrador del asistente", () => {
  it("resume cada pedido en una línea", () => {
    expect(draftSummary(itinerary)).toBe("2 días · 1 servicio del catálogo · 2 por confirmar");
    expect(draftSummary(quote)).toBe("3 pasajeros · 1 producto");
    expect(draftSummary({ ...itinerary, draft: { title: null, text: "Hola Ana, gracias por escribirnos.", pending: [], notes: "" } })).toBe("Hola Ana, gracias por escribirnos.");
  });

  it("muestra el itinerario día por día con el producto enlazado y lo que falta confirmar", () => {
    render(<DraftBody request={itinerary} />);
    expect(screen.getByText("Traslado al hotel y paseo suave.")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Machu Picchu 2D\/1N/ })).toHaveAttribute("href", "/catalogo/productos/CUS-MAPI-2D");
    const pending = screen.getByRole("region", { name: "Falta confirmar" });
    expect(within(pending).getAllByRole("listitem")).toHaveLength(2);
  });

  it("estima la cotización con el precio desde del catálogo", () => {
    render(<DraftBody request={quote} />);
    expect(screen.getByText("3 pasajeros")).toBeInTheDocument();
    expect(screen.getByText("Estimado con precios desde")).toBeInTheDocument();
    expect(screen.getAllByText(/US\$\s2\s550/).length).toBeGreaterThan(0);
  });

  it("la tarjeta muestra el título real y abre el borrador completo en el panel", () => {
    render(
      <ul>
        <RequestCard request={itinerary} index={0} />
      </ul>,
    );
    expect(screen.queryByText(/Borrador del asistente/)).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Ver borrador" }));
    expect(screen.getByRole("dialog")).toHaveTextContent("Tren a Aguas Calientes.");
    expect(screen.getByRole("dialog")).toHaveTextContent("Pedido: Pareja, 4 días en Cusco");
  });

  it("no redondea a cero un consumo pequeño", () => {
    expect(usagePct(1, 0.02)).toBe("< 1 %");
    expect(usagePct(0, 0)).toBe("0 %");
    expect(usagePct(400, 8)).toBe("8 %");
  });
});
