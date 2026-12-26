import { describe, expect, it } from "vitest";
import { leadStatusLabel } from "./leads";

describe("leadStatusLabel", () => {
  it("nombra en femenino los estados de una consulta", () => {
    expect(["nuevo", "contactado", "calificado", "convertido", "duplicado", "descartado"].map(leadStatusLabel)).toEqual(["Nueva", "Contactada", "Calificada", "Convertida", "Duplicada", "Descartada"]);
  });
});
