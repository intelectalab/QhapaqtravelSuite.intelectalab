import "@testing-library/jest-dom/vitest";
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { DomainsOverview, SiteDomain } from "@/lib/vitrina";

const refresh = vi.fn();

vi.mock("server-only", () => ({}));
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh, push: vi.fn(), replace: vi.fn() }), usePathname: () => "/canales/seo", useSearchParams: () => new URLSearchParams() }));
vi.mock("@/app/(backoffice)/canales/seo/actions", () => ({ addDomain: vi.fn(), addRedirect: vi.fn(), disableRedirect: vi.fn(), retireDomain: vi.fn(), runAudit: vi.fn(), savePage: vi.fn(), verifyDomain: vi.fn() }));

import { DomainsPanel } from "./SiteBrand";

const domain = (overrides: Partial<SiteDomain> = {}): SiteDomain => ({
  id: "d1",
  host: "www.andesviajes.pe",
  purpose: "principal",
  status: "pendiente_dns",
  ssl_status: "pendiente",
  ssl_expires_at: null,
  ssl_renews_on: null,
  verified_at: null,
  last_check_at: null,
  last_error: null,
  created_at: "2026-12-15T09:00:00-05:00",
  dns_deadline: new Date(Date.now() + 70 * 3_600_000).toISOString(),
  dns: [
    { type: "TXT", name: "_kipucontrol-verify.www.andesviajes.pe", value: "kipucontrol-verify=abc123", role: "verificar" },
    { type: "CNAME", name: "www.andesviajes.pe", value: "sites.kipucontrol.com", role: "apuntar" },
  ],
  ...overrides,
});

const overview = (items: SiteDomain[], providerReady = true): DomainsOverview => ({
  items,
  kpis: { total: items.length, verified: 0, pending: items.length },
  purposes: ["principal", "reservas", "blog"],
  fallback_host: "andes.kipucontrol.com",
  platform_host: "andes.kipucontrol.com",
  dns_wait_hours: 72,
  check_every_minutes: 10,
  renew_days: 30,
  provider_ready: providerReady,
});

const writeText = vi.fn(async () => undefined);

beforeEach(() => {
  Object.assign(navigator, { clipboard: { writeText } });
});

afterEach(() => {
  cleanup();
  vi.useRealTimers();
  refresh.mockClear();
  writeText.mockClear();
});

describe("Panel de dominios propios", () => {
  it("muestra el subdominio incluido siempre activo y cada registro con tipo, nombre y valor copiables", () => {
    render(<DomainsPanel domains={overview([domain()])} />);

    expect(screen.getByText("andes.kipucontrol.com")).toBeInTheDocument();
    expect(screen.getByText("Subdominio incluido")).toBeInTheDocument();
    expect(screen.getByText(/Demuestra que el dominio es tuyo/)).toBeInTheDocument();
    expect(screen.getByText(/Hace que el dominio muestre tu sitio/)).toBeInTheDocument();

    fireEvent.click(screen.getByText("kipucontrol-verify=abc123"));
    expect(writeText).toHaveBeenCalledWith("kipucontrol-verify=abc123");
    fireEvent.click(screen.getByText("CNAME"));
    expect(writeText).toHaveBeenCalledWith("CNAME");
  });

  it("indica cuánto puede tardar el DNS y cada cuánto se revisa", () => {
    render(<DomainsPanel domains={overview([domain()])} />);

    expect(screen.getByText(/pueden tardar hasta 72 h\. Lo revisamos cada 10 min; quedan 70 h/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Revisar ahora/ })).toBeInTheDocument();
  });

  it("refresca el estado solo mientras hay dominios esperando", () => {
    vi.useFakeTimers();
    const view = render(<DomainsPanel domains={overview([domain()])} />);
    act(() => vi.advanceTimersByTime(2 * 60_000));
    expect(refresh).toHaveBeenCalledTimes(1);

    view.rerender(<DomainsPanel domains={overview([domain({ status: "verificado", ssl_status: "emitido", ssl_expires_at: "2027-03-15T00:00:00Z", ssl_renews_on: "2027-02-13T00:00:00Z", dns_deadline: null })])} />);
    act(() => vi.advanceTimersByTime(10 * 60_000));
    expect(refresh).toHaveBeenCalledTimes(1);
    expect(screen.queryByText(/Demuestra que el dominio es tuyo/)).not.toBeInTheDocument();
  });

  it("ofrece reintentar el certificado cuando falló y avisa si el servicio no está habilitado", () => {
    render(<DomainsPanel domains={overview([domain({ status: "verificado", ssl_status: "error", last_error: "El emisor no pudo validar el dominio.", dns_deadline: null })], false)} />);

    expect(screen.getByRole("button", { name: /Reintentar certificado/ })).toBeInTheDocument();
    expect(screen.getByText("El emisor no pudo validar el dominio.")).toBeInTheDocument();
    expect(screen.getByText(/aún no están habilitados en la plataforma/)).toBeInTheDocument();
  });
});
