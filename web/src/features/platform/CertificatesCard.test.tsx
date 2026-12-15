import "@testing-library/jest-dom/vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { CertificatesOverview } from "@/lib/certificates";

vi.mock("server-only", () => ({}));
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn(), replace: vi.fn() }), usePathname: () => "/plataforma/integraciones/certificados", useSearchParams: () => new URLSearchParams() }));
vi.mock("@/app/plataforma/(consola)/integraciones/certificados/actions", () => ({ saveCertificates: vi.fn(), testCertificates: vi.fn() }));

import { CertificatesCard } from "./CertificatesCard";

afterEach(cleanup);

const overview = (overrides: Partial<CertificatesOverview> = {}): CertificatesOverview => ({
  driver: "acme",
  real: true,
  enforced: true,
  settings: { directory: "letsencrypt", directory_url: "", email: "ssl@kipucontrol.com", alert_days: 14, wildcard_mode: "manual", wildcard_provider: "", wildcard_owner: "Geraldine" },
  directory_url: "https://acme-v02.api.letsencrypt.org/directory",
  account_registered: true,
  tested_at: "2026-12-15T09:00:00-05:00",
  test_ok: true,
  test_message: "El emisor Let's Encrypt responde.",
  paths: { challenge: "/var/acme", certificates: "/var/certificados" },
  platform_domain: "kipucontrol.com",
  cname_target: "sites.kipucontrol.com",
  public_ip: null,
  reserved: ["www", "api", "app"],
  counts: { total: 4, issued: 2, waiting: 1, failed: 1 },
  attention: [{ id: "a1", host: "www.andesviajes.pe", tenant: "Andes Viajes", ssl_status: "error", ssl_expires_at: null, last_error: "El emisor no pudo validar el dominio.", last_check_at: null }],
  wildcard: { host: "*.kipucontrol.com", probe_host: "sites.kipucontrol.com", checked_at: "2026-12-15T07:00:00-05:00", ok: true, expires_at: "2026-12-25T00:00:00Z", days_left: 9, error: null, mode: "manual", provider: "", owner: "Geraldine" },
  lock_version: 3,
  ...overrides,
});

describe("Certificados en la consola", () => {
  it("muestra el emisor conectado, el comodín por vencer con su responsable y los dominios que fallaron", () => {
    render(<CertificatesCard data={overview()} />);

    expect(screen.getByText("Conectado")).toBeInTheDocument();
    expect(screen.getByText("Let's Encrypt")).toBeInTheDocument();
    expect(screen.getByText("Comodín *.kipucontrol.com")).toBeInTheDocument();
    expect(screen.getByText("Vence en 9 días")).toBeInTheDocument();
    expect(screen.getByText(/Manual guiada · Geraldine/)).toBeInTheDocument();
    expect(screen.getByText("www.andesviajes.pe")).toBeInTheDocument();
    expect(screen.getByText("El emisor no pudo validar el dominio.")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Probar/ })).toBeInTheDocument();
  });

  it("en producción sin el emisor real lo dice claro y no ofrece probar", () => {
    render(<CertificatesCard data={overview({ real: false, driver: "fake", attention: [], wildcard: { ...overview().wildcard, checked_at: null, ok: false, expires_at: null, days_left: null } })} />);

    expect(screen.getByText("Sin configurar")).toBeInTheDocument();
    expect(screen.getByText(/detenidos hasta activar el emisor real/)).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: /^Probar$/ })).not.toBeInTheDocument();
    expect(screen.getByText("Sin revisar")).toBeInTheDocument();
    expect(screen.getByText(/Ningún certificado falló/)).toBeInTheDocument();
  });
});
