import { departurePax, groupByDeparture } from "../src/departures";
import type { Assignment } from "../src/types";

const make = (id: string, code: string | null, pax = 2): Assignment =>
  ({
    id,
    passengers: Array.from({ length: pax }, (_, index) => ({ id: `${id}-${index}` })),
    departure: code ? { code, label: "Tour", language: "ES", passengers: 18, capacity: 20, meeting_point: null, reservations: [] } : null,
  }) as unknown as Assignment;

describe("salidas compartidas en la app", () => {
  it("muestra una sola tarjeta por salida y deja los servicios privados como están", () => {
    const list = [make("a", "SAL-2026-0001"), make("b", null), make("c", "SAL-2026-0001"), make("d", "SAL-2026-0002"), make("e", "SAL-2026-0001")];
    expect(groupByDeparture(list).map((item) => item.id)).toEqual(["a", "b", "d"]);
  });

  it("cuenta los pasajeros de toda la salida y no solo los de la reserva", () => {
    expect(departurePax(make("a", "SAL-2026-0001", 4))).toBe(18);
    expect(departurePax(make("b", null, 4))).toBe(4);
  });
});
