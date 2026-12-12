import { describe, expect, it } from "vitest";
import { lowerFirst, plural } from "./format";

describe("lowerFirst", () => {
  it("pasa a minúscula la primera letra de una frase común", () => {
    expect(lowerFirst("Solo se registra; se factura aparte")).toBe("solo se registra; se factura aparte");
  });

  it("respeta los nombres propios con mayúsculas internas", () => {
    expect(lowerFirst("KipuControl la factura en la suscripción del vendedor")).toBe("KipuControl la factura en la suscripción del vendedor");
  });
});

describe("plural", () => {
  it("usa el singular solo con uno", () => {
    expect(plural(1, "persona", "personas")).toBe("1 persona");
    expect(plural(0, "vez", "veces")).toBe("0 veces");
    expect(plural(6, "persona", "personas")).toBe("6 personas");
  });
});
