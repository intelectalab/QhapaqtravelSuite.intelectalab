import { describe, expect, it } from "vitest";
import { boardOrder, moveBlock, parseBoard } from "./homeBoard";

const BLOCKS = [{ id: "a", shown: true }, { id: "b", shown: false }, { id: "c", shown: true }];

describe("inicio configurable", () => {
  it("usa lo recomendado hasta que la persona lo cambia", () => {
    expect(boardOrder(BLOCKS, null)).toEqual(["a", "c"]);
    expect(boardOrder(BLOCKS, ["b", "a", "b", "retirado"])).toEqual(["b", "a"]);
    expect(boardOrder(BLOCKS, [])).toEqual([]);
  });

  it("mueve un bloque sin salirse de la lista", () => {
    expect(moveBlock(["a", "b", "c"], "c", -1)).toEqual(["a", "c", "b"]);
    expect(moveBlock(["a", "b"], "a", -1)).toEqual(["a", "b"]);
    expect(moveBlock(["a", "b"], "b", 1)).toEqual(["a", "b"]);
  });

  it("ignora un valor guardado dañado", () => {
    expect(parseBoard("{")).toBeNull();
    expect(parseBoard(null)).toBeNull();
    expect(parseBoard('["a",3]')).toEqual(["a"]);
  });
});
