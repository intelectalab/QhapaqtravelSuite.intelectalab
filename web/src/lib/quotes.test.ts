import { describe, expect, it } from "vitest";
import { availabilityWarning } from "./quotes";

describe("aviso de salida en el paso de ítems", () => {
  it("no avisa si la línea no depende de salidas o tiene cupo", () => {
    expect(availabilityWarning(null)).toBeNull();
    expect(availabilityWarning({ status: "disponible", departure: "SAL-0418", free: 8, note: "Salida SAL-0418: quedan 8 cupos.", alternatives: [] })).toBeNull();
  });

  it("sin salida en la fecha sugiere hasta tres con cupo y advierte del bloqueo al convertir", () => {
    const text = availabilityWarning({
      status: "sin_salida",
      departure: null,
      free: 0,
      note: "No hay salida programada en esa fecha.",
      alternatives: [
        { ref: "SAL-1", date: "2026-12-21", free: 8 },
        { ref: "SAL-2", date: "2026-12-23", free: 6 },
        { ref: "SAL-3", date: "2026-12-24", free: 4 },
        { ref: "SAL-4", date: "2026-12-26", free: 2 },
      ],
    });
    expect(text).toContain("No hay salida programada en esa fecha.");
    expect(text).toContain("(8)");
    expect(text).not.toContain("(2)");
    expect(text).toContain("la conversión en reserva se bloquea");
  });

  it("sin alternativas lo dice", () => {
    expect(availabilityWarning({ status: "sin_cupo", departure: "SAL-9", free: 1, note: "La salida SAL-9 tiene 1 cupos libres y la línea pide 2.", alternatives: [] })).toContain("No hay otra salida con cupo");
  });
});
