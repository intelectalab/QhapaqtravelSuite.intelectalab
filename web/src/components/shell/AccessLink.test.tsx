import "@testing-library/jest-dom/vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { AccessLink } from "./AccessLink";
import { WorkspaceProvider, type WorkspaceInfo } from "./Workspace";

afterEach(cleanup);

const workspace = (screens: Record<string, boolean>): WorkspaceInfo => ({
  navigation: "agency",
  userId: "u",
  role: "operations",
  account: { name: "Agencia", detail: null, initials: "A" },
  person: { name: "Persona", email: "persona@agencia.test", detail: "Operaciones", color: null },
  logoutHref: "/salir",
  counts: {},
  screens,
});

describe("AccessLink", () => {
  it("enlaza cuando el rol puede abrir la pantalla", () => {
    render(<WorkspaceProvider value={workspace({ "/crm/clientes": true })}><AccessLink href="/crm/clientes/CLI-1">Ana</AccessLink></WorkspaceProvider>);
    expect(screen.getByRole("link", { name: "Ana" })).toHaveAttribute("href", "/crm/clientes/CLI-1");
  });

  it("deja solo el texto cuando el rol no puede abrirla", () => {
    render(<WorkspaceProvider value={workspace({ "/crm/clientes": false })}><AccessLink href="/crm/clientes/CLI-1?seccion=pagos" className="font-semibold" linkClassName="text-accent">Ana</AccessLink></WorkspaceProvider>);
    expect(screen.queryByRole("link")).toBeNull();
    expect(screen.getByText("Ana")).toHaveClass("font-semibold");
    expect(screen.getByText("Ana")).not.toHaveClass("text-accent");
  });

  it("oculta la acción cuando no queda nada que leer", () => {
    render(<WorkspaceProvider value={workspace({ "/cotizaciones": false })}><AccessLink href="/cotizaciones/COT-1" hideWhenBlocked>Abrir</AccessLink></WorkspaceProvider>);
    expect(screen.queryByText("Abrir")).toBeNull();
  });
});
