import "@testing-library/jest-dom/vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { QuoteDetail } from "@/lib/quotes";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));
vi.mock("@/app/(backoffice)/cotizaciones/actions", () => ({ quoteStep: vi.fn() }));

const { PLATFORM_MAIL_NOTICE, SendFields } = await import("./QuoteActions");

afterEach(cleanup);

const quote = (mail_sender: QuoteDetail["mail_sender"]) =>
  ({ title: "Cusco clásico", version: 1, valid_until: "2026-12-31", days_left: 20, internal: null, share: null, contact: { email: "cliente@example.com", phone: "987654321" }, mail_sender }) as unknown as QuoteDetail;

describe("enviar la cotización al cliente", () => {
  it("avisa que el correo sale con la cuenta de KipuControl si la agencia no conectó el suyo", () => {
    render(<SendFields quote={quote("plataforma")} />);
    expect(screen.getByText(PLATFORM_MAIL_NOTICE)).toBeInTheDocument();
  });

  it("con el correo de la agencia conectado no muestra el aviso", () => {
    render(<SendFields quote={quote("agencia")} />);
    expect(screen.queryByText(PLATFORM_MAIL_NOTICE)).not.toBeInTheDocument();
  });
});
