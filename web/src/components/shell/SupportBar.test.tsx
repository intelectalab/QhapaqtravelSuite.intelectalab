import "@testing-library/jest-dom/vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import type { Me } from "@/lib/me";
import { supportReturn } from "@/lib/support-session";
import { SessionProvider } from "./SessionProvider";
import { SupportBar } from "./SupportBar";

afterEach(cleanup);

const me = (support: Me["support"]) => ({ tenant: { name: "Andes Horizonte" }, support }) as Me;

describe("SupportBar", () => {
  it("dice en qué agencia está soporte, por qué, y ofrece volver a la consola", () => {
    render(<SessionProvider me={me({ by: "Persona", reason: "Revisar una reserva", expires_at: "2026-12-28T20:30:00Z" })}><SupportBar /></SessionProvider>);
    expect(screen.getByRole("status")).toHaveTextContent("Estás en Andes Horizonte como soporte");
    expect(screen.getByRole("status")).toHaveTextContent("Motivo: Revisar una reserva");
    expect(screen.getByRole("link", { name: "Volver a la consola" })).toHaveAttribute("href", "/soporte/salir");
  });

  it("no aparece en una sesión normal", () => {
    render(<SessionProvider me={me(null)}><SupportBar /></SessionProvider>);
    expect(screen.queryByRole("status")).toBeNull();
  });
});

describe("supportReturn", () => {
  it("vuelve a la ficha de la agencia o, si no se sabe cuál, a la lista", () => {
    expect(supportReturn("TNT-0001")).toBe("/plataforma/agencias/TNT-0001");
    expect(supportReturn(null)).toBe("/plataforma/agencias");
  });
});
