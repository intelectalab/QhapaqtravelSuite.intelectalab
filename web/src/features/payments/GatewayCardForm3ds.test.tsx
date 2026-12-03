import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { GatewayInfo, GatewaySession, PayResult } from "@/lib/payment-gateway";
import { GatewayCardForm } from "./GatewayCardForm";

const authenticateCard = vi.fn();

vi.mock("./gateway-widgets", async (original) => {
  const actual = await original<typeof import("./gateway-widgets")>();
  return {
    ...actual,
    mountWidget: async (_embed: unknown, handlers: { onToken: (token: string) => void }) => {
      setTimeout(() => handlers.onToken("tkn_test_3ds"), 0);
      return () => undefined;
    },
    authenticateCard: (...args: unknown[]) => authenticateCard(...args),
  };
});

afterEach(() => {
  cleanup();
  authenticateCard.mockReset();
});

const culqi: GatewayInfo = { provider: "culqi", label: "Culqi", mode: "sandbox", embedded: true };

const session: GatewaySession = { session_id: "firmada.3ds", gateway: "culqi", amount: "120.00", currency: "PEN", expires_at: "2026-12-01T10:00:00-05:00", embed: { provider: "culqi", label: "Culqi", mode: "sandbox", public_key: "pk_test_1", amount: 12000, email: "cliente@viajes.pe", three_ds_script: "https://3ds.culqi.com" } };

function setup(results: PayResult[]) {
  const onToken = vi.fn(async () => results.shift() ?? { ok: false, message: "sin respuesta" });
  const onPaid = vi.fn();
  render(<GatewayCardForm info={culqi} amountLabel="S/ 120.00" openSession={async () => ({ ok: true, session })} onToken={onToken} onPaid={onPaid} />);
  fireEvent.click(screen.getByRole("button", { name: "Pagar S/ 120.00 con tarjeta" }));
  return { onToken, onPaid };
}

describe("3-D Secure de Culqi en el formulario de pago", () => {
  it("cuando el banco pide verificar, autentica y reenvía el mismo token con los datos 3DS en la misma sesión", async () => {
    authenticateCard.mockResolvedValue({ parameters: { eci: "05", cavv: "AAAB", xid: "X1", protocolVersion: "2.1.0", directoryServerTransactionId: "ds-1" }, device: "dev-123" });
    const { onToken, onPaid } = setup([{ ok: false, message: "Tu banco pide verificar esta compra.", authenticate: true }, { ok: true, message: "Pago aprobado." }]);

    await waitFor(() => expect(onPaid).toHaveBeenCalledWith("Pago aprobado."));
    expect(authenticateCard).toHaveBeenCalledWith(expect.objectContaining({ provider: "culqi" }), "tkn_test_3ds");
    expect(onToken).toHaveBeenNthCalledWith(1, "tkn_test_3ds", "firmada.3ds");
    const resent = JSON.parse(String((onToken.mock.calls[1] as unknown[])[0]));
    expect(resent).toEqual({ source: "tkn_test_3ds", authentication_3DS: { eci: "05", cavv: "AAAB", xid: "X1", protocolVersion: "2.1.0", directoryServerTransactionId: "ds-1" }, device: "dev-123" });
    expect((onToken.mock.calls[1] as unknown[])[1]).toBe("firmada.3ds");
  });

  it("si la verificación falla muestra el mensaje y no reenvía el cobro", async () => {
    authenticateCard.mockRejectedValue(new Error("Tu banco no pudo verificar la compra. Prueba con otra tarjeta u otro medio de pago."));
    const { onToken } = setup([{ ok: false, message: "Tu banco pide verificar esta compra.", authenticate: true }]);

    expect(await screen.findByText("Tu banco no pudo verificar la compra. Prueba con otra tarjeta u otro medio de pago.")).toBeInTheDocument();
    expect(onToken).toHaveBeenCalledTimes(1);
  });
});
