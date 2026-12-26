import { describe, expect, it } from "vitest";
import { priceRuleKindLabel, ruleValue } from "./catalog-pricing";

describe("priceRuleKindLabel", () => {
  it("muestra la ganancia con su nombre y conserva los demás tipos", () => {
    expect(priceRuleKindLabel("Markup %")).toBe("Ganancia % sobre costo");
    expect(priceRuleKindLabel("Markup fijo")).toBe("Ganancia fija sobre costo");
    expect(priceRuleKindLabel("Descuento %")).toBe("Descuento %");
  });
});

describe("ruleValue", () => {
  it("muestra en porcentaje la regla de ganancia que envía la API", () => {
    expect(ruleValue({ kind: "Markup %", value: 20, currency: null })).toBe("20 %");
  });
});
