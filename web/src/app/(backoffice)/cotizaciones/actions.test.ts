import { beforeEach, describe, expect, it, vi } from "vitest";

const apiFetch = vi.fn();

vi.mock("next/cache", () => ({ revalidatePath: vi.fn() }));
vi.mock("@/lib/server/api", () => ({ apiFetch: (...args: unknown[]) => apiFetch(...args) }));

const { createAlternativeVersion } = await import("./actions");

const form = (entries: Record<string, string>) => {
  const data = new FormData();
  Object.entries(entries).forEach(([key, value]) => data.append(key, value));
  return data;
};

describe("versión con salida alternativa", () => {
  beforeEach(() => apiFetch.mockReset());

  it("no crea la versión si falta elegir la salida de un ítem bloqueado", async () => {
    const result = await createAlternativeVersion({ message: null, done: false }, form({ code: "COT-2026-00195", lock_version: "3", edit: "0", required_dates: "2", date_1: "2026-12-21", date_2: "" }));

    expect(result).toEqual({ message: "Elige una salida alternativa para cada ítem bloqueado.", done: false });
    expect(apiFetch).not.toHaveBeenCalled();
  });

  it("con todas las salidas elegidas envía las fechas", async () => {
    apiFetch.mockResolvedValue({ ok: true, data: { code: "COT-2026-00195", version: 2 } });

    const result = await createAlternativeVersion({ message: null, done: false }, form({ code: "COT-2026-00195", lock_version: "3", edit: "0", required_dates: "1", date_2: "2026-12-21" }));

    expect(apiFetch).toHaveBeenCalledWith("/quotes/COT-2026-00195/versions", { method: "POST", body: { dates: [{ line: 2, date: "2026-12-21" }], lock_version: 3 } });
    expect(result).toEqual({ message: null, done: true, version: 2, edit: false });
  });
});
