import { describe, expect, it } from "vitest";
import { driverOptions, guideOnly } from "./operations";

const driver = (expires_on: string | null, status = "disponible") => ({ value: "d1", label: "Víctor Hanco Mayta", hint: `A-IIb · ${status}`, license_class: "A-IIb", status, expires_on });

describe("conductores en Asignar recursos", () => {
  it("marca la licencia vencida en la misma lista y no deja elegirla", () => {
    const [option] = driverOptions([driver("2026-11-20")], "2026-12-16", "2026-12-10");
    expect(option.hint).toBe("A-IIb · licencia vencida");
    expect(option.disabled).toBe(true);
  });

  it("marca la licencia que vence antes del servicio", () => {
    const [option] = driverOptions([driver("2026-12-15")], "2026-12-16", "2026-12-10");
    expect(option.hint).toContain("antes del servicio");
    expect(option.disabled).toBe(true);
  });

  it("avisa sin bloquear la que vence en los próximos 30 días y conserva el estado si no está disponible", () => {
    const [option] = driverOptions([driver("2026-12-30", "descanso")], "2026-12-16", "2026-12-10");
    expect(option.hint).toMatch(/^A-IIb · descanso · licencia vence el/);
    expect(option.disabled).toBe(false);
  });

  it("deja igual al conductor con la licencia vigente", () => {
    const [option] = driverOptions([driver("2027-06-01")], "2026-12-16", "2026-12-10");
    expect(option).toEqual({ value: "d1", label: "Víctor Hanco Mayta", hint: "A-IIb · disponible" });
  });
});

describe("líneas que solo llevan guía", () => {
  it("reconoce la línea de guía y no la de tour completo", () => {
    expect(guideOnly({ needs: ["guide"] })).toBe(true);
    expect(guideOnly({ needs: ["guide", "driver", "vehicle"] })).toBe(false);
    expect(guideOnly({})).toBe(false);
  });
});
