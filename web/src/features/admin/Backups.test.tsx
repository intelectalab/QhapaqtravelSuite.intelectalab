import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { BackupItem, BackupsOverview, TrashItem } from "@/lib/backups";

vi.mock("server-only", () => ({}));
vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn(), replace: vi.fn() }), usePathname: () => "/admin/respaldos", useSearchParams: () => new URLSearchParams() }));
vi.mock("@/app/(backoffice)/admin/respaldos/actions", () => ({
  requestBackup: vi.fn(),
  saveBackupSchedule: vi.fn(),
  restoreRecord: vi.fn(async () => ({ ok: false, message: "El registro padre está en la papelera.", parent: { table: "crm_clients", id: "x", label: "Ana Torres", module: "Clientes", restorable: true } })),
}));

import { BackupsPanel } from "./Backups";
import { TrashTable } from "./Trash";

afterEach(cleanup);

const item = (overrides: Partial<BackupItem> = {}): BackupItem => ({ code: "RSP-0001", trigger: "manual", trigger_label: "Manual", status: "disponible", status_label: "Listo", requested_by: "Lucía Quispe", size_bytes: 2_400_000, rows: 1520, sheets: 48, created_at: "2026-12-08T10:00:00-05:00", finished_at: "2026-12-08T10:02:00-05:00", expires_at: "2026-12-15T10:00:00-05:00", error: null, can_download: true, ...overrides });

const overview = (items: BackupItem[], inProgress: string | null = null): BackupsOverview => ({
  items,
  schedule: { frequency: "weekly", weekday: 1, time: "03:00" },
  summary: { last: null, next_scheduled_at: "2026-12-14T03:00:00-05:00", in_progress: inProgress },
  options: { frequencies: [{ value: "off", label: "Desactivada" }, { value: "weekly", label: "Semanal" }, { value: "monthly", label: "Mensual" }], retention_days: 7 },
});

describe("copias de la agencia", () => {
  it("con una copia en curso el botón queda deshabilitado y explica por qué", () => {
    render(<BackupsPanel data={overview([item({ code: "RSP-0002", status: "procesando", status_label: "Procesando", can_download: false })], "RSP-0002")} />);
    expect(screen.getByRole("button", { name: "Hacer respaldo ahora" })).toBeDisabled();
    fireEvent.click(screen.getByRole("button", { name: "Por qué no está disponible" }));
    expect(screen.getByText(/Ya hay un respaldo en curso/)).toBeInTheDocument();
  });

  it("una copia vencida no ofrece descarga", () => {
    render(<BackupsPanel data={overview([item({ code: "RSP-0003", status: "vencido", status_label: "Vencido", can_download: false })])} />);
    expect(screen.getAllByText("RSP-0003").length).toBeGreaterThan(0);
    expect(screen.queryByRole("button", { name: /Descargar/ })).not.toBeInTheDocument();
  });
});

describe("papelera", () => {
  it("si el padre también está borrado, pide restaurarlo primero", async () => {
    const row: TrashItem = { table: "quote_quotes", id: "q1", module: "Cotizaciones", label: "COT-2026-0012 · Ana Torres", deleted_by: "Lucía Quispe", deleted_at: "2026-12-07T09:00:00-05:00", can_restore: true };
    render(<TrashTable rows={[row]} />);
    fireEvent.click(screen.getAllByRole("button", { name: "Restaurar COT-2026-0012 · Ana Torres" })[0]);
    expect(await screen.findByText("Restaurar primero Ana Torres (Clientes)")).toBeInTheDocument();
  });
});
