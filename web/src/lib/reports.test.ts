import { describe, expect, it } from "vitest";
import { leadConversion, leadConversionText } from "./reports";

describe("conversión de leads", () => {
  it("cuenta convertidos entre los no duplicados y el texto usa la misma base", () => {
    const statuses = [...Array(9).fill("nuevo"), "convertido", "convertido", "duplicado"];
    const conversion = leadConversion(statuses);
    expect(conversion).toEqual({ total: 12, valid: 11, converted: 2, rate: 18.2 });
    expect(leadConversionText(conversion)).toBe("2 de 11 consultas se convirtieron en cliente y oportunidad · 1 duplicado no cuenta");
  });

  it("sin leads válidos no hay tasa", () => {
    expect(leadConversion(["duplicado"]).rate).toBeNull();
    expect(leadConversionText({ total: 1, valid: 1, converted: 0 })).toBe("0 de 1 consulta se convirtieron en cliente y oportunidad");
  });
});
