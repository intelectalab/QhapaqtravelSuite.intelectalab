import { describe, expect, it } from "vitest";
import { legalBlocks, LEGAL_PAGES, originalLegal } from "./legal";

describe("textos legales", () => {
  it("separa párrafos y listas", () => {
    expect(legalBlocks("Uno\n\nDos\n- a\n- b\n\n- c\nTres")).toEqual([
      { type: "text", text: "Uno" },
      { type: "text", text: "Dos" },
      { type: "list", items: ["a", "b"] },
      { type: "list", items: ["c"] },
      { type: "text", text: "Tres" },
    ]);
  });

  it("los originales tienen apartados con texto y títulos distintos", () => {
    for (const page of LEGAL_PAGES) {
      const text = originalLegal(page.key);
      expect(text.title).toBe(page.label);
      expect(new Set(text.sections.map((section) => section.title)).size).toBe(text.sections.length);
      expect(text.sections.every((section) => legalBlocks(section.body).length > 0)).toBe(true);
    }
  });
});
