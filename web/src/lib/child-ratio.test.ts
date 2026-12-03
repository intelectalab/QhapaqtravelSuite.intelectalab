import { describe, expect, it } from "vitest";
import { adultsNeeded, childRatioExample, childRatioRule } from "./child-ratio";

describe("adultos por niños", () => {
  it("pide un grupo completo de adultos por cada grupo de niños empezado", () => {
    expect(adultsNeeded({ adults: 2, children: 5 }, 0)).toBe(0);
    expect(adultsNeeded({ adults: 2, children: 5 }, 5)).toBe(2);
    expect(adultsNeeded({ adults: 2, children: 5 }, 6)).toBe(4);
    expect(adultsNeeded({ adults: 1, children: 2 }, 3)).toBe(2);
  });

  it("redacta la regla y un ejemplo en singular o plural", () => {
    expect(childRatioRule({ adults: 1, children: 1 })).toBe("Mínimo 1 adulto por cada 1 niño");
    expect(childRatioExample({ enabled: true, adults: 2, children: 5 })).toBe("Mínimo 2 adultos por cada 5 niños. Ejemplo: con 6 niños se necesitan al menos 4 adultos.");
    expect(childRatioExample({ enabled: false, adults: 1, children: 2 })).toContain("Sin límite");
  });
});
