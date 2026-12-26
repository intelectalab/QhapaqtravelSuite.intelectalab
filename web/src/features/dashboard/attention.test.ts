import { describe, expect, it } from "vitest";
import type { ExecutiveData, OperationsData, SalesData } from "@/lib/dashboard";
import { daysUntil, executiveAttention, operationsAttention, salesAttention } from "./attention";

const TODAY = "2026-12-23";
const departure = (date: string, guide: string | null) => ({ ref: date, product: `Paracas ${date}`, date, time: "04:30", capacity: 30, sold: 10, guide });
const executive = (over: Partial<ExecutiveData>) => ({ today: TODAY, kpis: { receivable: { open: 0, overdue: 0, overdue_count: 0 } }, critical: null, departures: [], activities: [], quotes: [], ...over }) as unknown as ExecutiveData;

describe("pendientes del inicio", () => {
  it("cuenta días entre fechas sin depender de la hora", () => {
    expect(daysUntil(TODAY, "2026-12-26")).toBe(3);
    expect(daysUntil(TODAY, "2026-12-22")).toBe(-1);
  });

  it("avisa solo de las salidas sin guía de los próximos 7 días", () => {
    const items = executiveAttention(executive({ departures: [departure("2026-12-20", null), departure("2026-12-24", null), departure("2026-12-25", "Raúl"), departure("2027-01-10", null)] }));
    expect(items.map((item) => item.id)).toEqual(["guide"]);
    expect(items[0]!.title).toBe("1 salida de esta semana sin guía");
  });

  it("no inventa pendientes cuando no hay nada", () => {
    expect(executiveAttention(executive({}))).toEqual([]);
  });

  it("pone primero a quien espera la primera respuesta y respeta el permiso de tomar", () => {
    const data = { leads: [{ code: "L", name: "Rosa", status: "nuevo" }], pool: [{ code: "P", name: "Ana" }], activities: { due: [], next: [] }, expiring: [], kpis: { activities: { due: 2 }, quotes: { expiring: 0 } }, can: { take: false } } as unknown as SalesData;
    expect(salesAttention(data).map((item) => item.id)).toEqual(["new", "due"]);
    expect(salesAttention({ ...data, can: { ...data.can, take: true } }).map((item) => item.id)).toEqual(["new", "due", "pool"]);
  });

  it("la incidencia crítica no se repite como incidencia abierta", () => {
    const data = { critical: { code: "INC-1", title: "Bus averiado", reservation: null }, assignments: [], unconfirmed: [], incidents: [], kpis: { assignments: { within3: 0 }, unconfirmed: { services: 0 }, vouchers: { to_issue: 0 }, incidents: { open: 1 } } } as unknown as OperationsData;
    expect(operationsAttention(data).map((item) => item.id)).toEqual(["critical"]);
  });
});
