import { describe, expect, it } from "vitest";
import { guessPersonName, personNameBody } from "./person-name";

describe("nombres en tres campos", () => {
  it("propone nombres y apellidos a partir de un nombre completo", () => {
    expect(guessPersonName("Lucía Quispe Mamani")).toEqual({ given_names: "Lucía", paternal_surname: "Quispe", maternal_surname: "Mamani" });
    expect(guessPersonName("Thomas Keller")).toEqual({ given_names: "Thomas", paternal_surname: "Keller", maternal_surname: null });
    expect(guessPersonName("  ")).toEqual({ given_names: null, paternal_surname: null, maternal_surname: null });
  });

  it("lee los tres campos del formulario sin espacios sobrantes", () => {
    const form = new FormData();
    form.set("given_names", " Rosa ");
    form.set("paternal_surname", "Quispe");
    form.set("maternal_surname", "");
    expect(personNameBody(form)).toEqual({ given_names: "Rosa", paternal_surname: "Quispe", maternal_surname: null });
  });
});
