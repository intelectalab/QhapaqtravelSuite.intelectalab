import { describe, expect, it } from "vitest";
import { isValidRuc, rucCheckDigit } from "./ruc";

describe("isValidRuc", () => {
  it("acepta RUC con dígito verificador correcto", () => {
    expect(isValidRuc("20100047218")).toBe(true);
    expect(isValidRuc("20131312955")).toBe(true);
    expect(rucCheckDigit("2010004721")).toBe(8);
  });

  it("rechaza dígito verificador incorrecto o formato inválido", () => {
    expect(isValidRuc("20100047219")).toBe(false);
    expect(isValidRuc("30100047218")).toBe(false);
    expect(isValidRuc("2010004721")).toBe(false);
  });
});
