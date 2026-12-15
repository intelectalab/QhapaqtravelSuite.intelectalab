import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { DestinationOverview, PitrState, PlatformBackupItem, PlatformBackupsOverview } from "@/lib/platformBackups";

vi.mock("server-only", () => ({}));
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn(), replace: vi.fn() }), usePathname: () => "/plataforma/respaldos", useSearchParams: () => new URLSearchParams() }));
vi.mock("@/app/plataforma/(consola)/respaldos/actions", () => ({
  runPlatformBackup: vi.fn(),
  generateBackupKeys: vi.fn(),
  saveBackupDestination: vi.fn(),
  testBackupDestination: vi.fn(),
  saveBackupRetention: vi.fn(),
  extractTenant: vi.fn(),
  startRestoreTest: vi.fn(),
}));

import { PrivateKeyPanel } from "./BackupKeys";
import { BackupStatus } from "./BackupStatus";

afterEach(cleanup);

const copy = (overrides: Partial<PlatformBackupItem> = {}): PlatformBackupItem => ({
  id: "0193f0aa-0000-7000-8000-000000000001",
  kind: "diaria",
  kind_label: "Diaria",
  status: "ok",
  started_at: "2026-12-08T03:00:00-05:00",
  finished_at: "2026-12-08T03:04:00-05:00",
  size_bytes: 48_000_000,
  checksum: "a".repeat(64),
  location: "servidor",
  remote_status: "sin_destino",
  encrypted: false,
  tables: 310,
  rows: 120_000,
  files: 84,
  steps: [],
  remote_error: null,
  tenant: null,
  reason: null,
  source_id: null,
  result: null,
  expires_at: null,
  error: null,
  requested_by: null,
  ...overrides,
});

const pitr = (overrides: Partial<PitrState> = {}): PitrState => ({
  available: true,
  last_archived_at: "2026-12-08T10:58:00-05:00",
  last_failed_at: null,
  last_failed_wal: null,
  recoverable_from: "2026-12-01T02:00:00-05:00",
  last_full_at: "2026-12-07T02:10:00-05:00",
  last_backup: { type: "diff", at: "2026-12-08T02:05:00-05:00", size_bytes: 12_000_000 },
  last_run: null,
  backups: 3,
  repos: [{ name: "Servidor", status: "ok", encrypted: false }],
  stale: false,
  message: null,
  checked_at: "2026-12-08T11:00:00-05:00",
  ...overrides,
});

const destination = (overrides: Partial<DestinationOverview> = {}): DestinationOverview => ({
  type: "sftp",
  configured: true,
  options: { host: "respaldos.ejemplo.pe", port: 22, username: "kipu", path: "/copias", private_key_set: true, private_key_hint: null, password_set: false, password_hint: null },
  verified_at: "2026-12-08T09:00:00-05:00",
  last_test: { ok: true, message: "Conexión correcta", at: "2026-12-08T09:00:00-05:00" },
  retention: { daily_local: 14, daily_remote: 30, pitr_full_local: 2, pitr_full_remote: 4 },
  keys: { configured: true, public_key: "age1prueba", generated_at: "2026-12-08T09:00:00-05:00" },
  pitr_remote: true,
  fake_allowed: false,
  ...overrides,
});

const overview = (overrides: Partial<PlatformBackupsOverview["summary"]> = {}): PlatformBackupsOverview => ({
  items: [copy()],
  summary: { last_daily: copy(), last_ok: copy(), last_test: copy({ kind: "prueba", kind_label: "Prueba de restauración" }), in_progress: false, destination: destination(), pitr: pitr(), issues: [], ...overrides },
});

describe("estado de los respaldos de la plataforma", () => {
  it("sin destino externo la tarjeta de destino queda en alerta y nunca dice «Al día»", () => {
    render(<BackupStatus data={overview({ destination: destination({ type: "none", configured: false, options: {}, verified_at: null, last_test: null, pitr_remote: false }), issues: [{ code: "sin_destino", severity: "aviso", title: "Las copias no salen del servidor", detail: "No hay un destino externo configurado." }] })} />);
    const card = screen.getByTestId("backup-card:destino");
    expect(card).toHaveAttribute("data-tone", "bad");
    expect(within(card).queryByText("Al día")).not.toBeInTheDocument();
    expect(within(card).getByText("Sin destino")).toBeInTheDocument();
  });

  it("con la copia continua detenida la tarjeta dice desde cuándo", () => {
    render(<BackupStatus data={overview({ pitr: pitr({ stale: true, last_archived_at: "2026-12-08T09:40:00-05:00" }) })} />);
    const card = screen.getByTestId("backup-card:continua");
    expect(card).toHaveAttribute("data-tone", "bad");
    expect(within(card).getByText(/^Detenida desde/)).toBeInTheDocument();
  });

  it("todo al día muestra las cuatro tarjetas en verde", () => {
    render(<BackupStatus data={overview()} />);
    for (const id of ["diaria", "continua", "destino", "prueba"]) expect(screen.getByTestId(`backup-card:${id}`)).toHaveAttribute("data-tone", "ok");
  });
});

describe("destino", () => {
  it("el aviso de copia continua solo local es solo para SFTP con contraseña", () => {
    render(<BackupStatus data={overview({ destination: destination({ type: "s3", pitr_remote: true }) })} />);
    expect(screen.getByTestId("backup-card:destino")).toHaveAttribute("data-tone", "ok");
    cleanup();
    render(<BackupStatus data={overview({ destination: destination({ type: "fake", options: { label: "Prueba" }, pitr_remote: false }) })} />);
    expect(within(screen.getByTestId("backup-card:destino")).queryByText("Continua solo local")).not.toBeInTheDocument();
    cleanup();
    render(<BackupStatus data={overview({ destination: destination({ pitr_remote: false }) })} />);
    expect(within(screen.getByTestId("backup-card:destino")).getByText("Continua solo local")).toBeInTheDocument();
  });
});

describe("clave privada", () => {
  it("el panel no se cierra hasta marcar que ya se guardó fuera de la plataforma", () => {
    const onClose = vi.fn();
    render(<PrivateKeyPanel privateKey="AGE-SECRET-KEY-1PRUEBA" onClose={onClose} />);
    const close = screen.getByRole("button", { name: "Listo, cerrar" });
    expect(close).toBeDisabled();
    fireEvent.keyDown(document.activeElement ?? document.body, { key: "Escape" });
    fireEvent.click(screen.getByRole("button", { name: "Cerrar" }));
    expect(onClose).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole("checkbox", { name: "Ya la guardé fuera de KipuControl" }));
    fireEvent.click(close);
    expect(onClose).toHaveBeenCalledOnce();
  });
});
