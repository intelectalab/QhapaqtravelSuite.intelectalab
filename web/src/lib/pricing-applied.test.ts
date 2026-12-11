import { describe, expect, it } from "vitest";
import { pricingText } from "./pricing-applied";

describe("pricingText", () => {
  it("no repite la palabra temporada cuando el nombre ya la incluye", () => {
    expect(pricingText({ season: { ref: "TEM-1", name: "Temporada baja — lluvias", factor: "0.88", label: "Temporada baja — lluvias ×0.88" }, dynamic: null })).toBe("temporada baja — lluvias ×0.88");
  });

  it("antepone temporada cuando el nombre no la incluye", () => {
    expect(pricingText({ season: { ref: "TEM-2", name: "Fiestas Patrias", factor: "1.2", label: "Fiestas Patrias ×1.2" }, dynamic: null })).toBe("temporada Fiestas Patrias ×1.2");
  });
});
