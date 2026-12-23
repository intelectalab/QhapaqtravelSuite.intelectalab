import { describe, expect, it } from "vitest";
import { auditText } from "./platformBilling";

describe("auditText", () => {
  it("traduce los estados internos y respeta el resto del texto", () => {
    expect(auditText("paid")).toBe("pagada");
    expect(auditText("FQ01-00000202 · uncollectible")).toBe("FQ01-00000202 · incobrable");
    expect(auditText("Plan Starter")).toBe("Plan Starter");
    expect(auditText(null)).toBe("");
  });
});
