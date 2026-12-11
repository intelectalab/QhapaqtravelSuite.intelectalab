import { describe, expect, it } from "vitest";
import { articleOutline, countWords, parseArticle, parseInline, plainText } from "./article";
import { docToMarkdown, markdownToDoc } from "./article-editor";

describe("parseArticle", () => {
  it("reconoce subtítulos, listas numeradas, citas, consejos y separadores", () => {
    const blocks = parseArticle(["## Requisitos", "### Del negocio", "1. RUC activo", "2. Clave SOL", "> Dato: 38 % más", "> Una cita sin título", "---"].join("\n"));

    expect(blocks.map((block) => block.kind)).toEqual(["heading", "heading", "list", "tip", "quote", "rule"]);
    expect(blocks[1]).toEqual({ kind: "heading", level: 3, id: "del-negocio", text: "Del negocio" });
    expect(blocks[2]).toEqual({ kind: "list", ordered: true, items: ["RUC activo", "Clave SOL"] });
  });

  it("solo los subtítulos principales entran al índice", () => {
    expect(articleOutline("## Uno\n### Detalle\n## **Dos**")).toEqual([{ id: "uno", text: "Uno" }, { id: "dos", text: "Dos" }]);
  });
});

describe("parseInline", () => {
  it("separa negrita, cursiva y enlaces seguros", () => {
    expect(parseInline("Ten **RUC activo** y _Clave SOL_ en [SUNAT](https://sunat.gob.pe)")).toEqual([
      { kind: "text", text: "Ten " },
      { kind: "bold", children: [{ kind: "text", text: "RUC activo" }] },
      { kind: "text", text: " y " },
      { kind: "italic", children: [{ kind: "text", text: "Clave SOL" }] },
      { kind: "text", text: " en " },
      { kind: "link", href: "https://sunat.gob.pe", children: [{ kind: "text", text: "SUNAT" }] },
    ]);
  });

  it("descarta enlaces con esquemas peligrosos y respeta los guiones bajos dentro de palabras", () => {
    expect(parseInline("[clic](javascript:alert(1))")).toEqual([{ kind: "text", text: "clic" }, { kind: "text", text: ")" }]);
    expect(plainText("archivo_final_v2")).toBe("archivo_final_v2");
  });

  it("cuenta palabras sin marcas", () => {
    expect(countWords("## Título largo\n**Dos** palabras\n- una")).toBe(5);
  });
});

describe("editor", () => {
  it("convierte ida y vuelta sin perder el formato", () => {
    const body = ["## Requisitos previos", "Debes tener **RUC activo**, _Clave SOL_ y [domicilio habido](https://sunat.gob.pe).", "### Detalle", "- Uno\n- **Dos**", "1. Primero\n2. Segundo", "> Dato: el 38 % cierra el mismo día", "---", "| Plan | Precio |", "| Básico | S/ 99 |", "[[maqueta:cotizador]]"].join("\n\n");

    expect(docToMarkdown(markdownToDoc(body))).toBe(body);
  });

  it("anida negrita y cursiva dentro de un enlace", () => {
    const doc = { type: "doc", content: [{ type: "paragraph", content: [{ type: "text", text: "guía", marks: [{ type: "italic" }, { type: "link", attrs: { href: "/blog/guia" } }, { type: "bold" }] }] }] };

    expect(docToMarkdown(doc)).toBe("[**_guía_**](/blog/guia)");
    expect(parseInline("[**_guía_**](/blog/guia)")).toEqual([{ kind: "link", href: "/blog/guia", children: [{ kind: "bold", children: [{ kind: "italic", children: [{ kind: "text", text: "guía" }] }] }] }]);
  });

  it("un documento vacío queda como texto vacío", () => {
    expect(docToMarkdown(markdownToDoc(""))).toBe("");
  });

  it("las imágenes son un bloque propio, no cuentan como palabras y vuelven igual del editor", () => {
    const id = "01a2b3c4-0000-7000-8000-000000000001";
    const body = ["## Plaza Mayor", `![Balcones de la Plaza Mayor](imagen:${id})`, "Texto con cuatro palabras."].join("\n");

    expect(parseArticle(body)[1]).toEqual({ kind: "image", id, alt: "Balcones de la Plaza Mayor" });
    expect(countWords(body)).toBe(6);
    expect(markdownToDoc(body, (key) => `/img/${key}`).content?.[1]).toEqual({ type: "image", attrs: { src: `/img/${id}`, alt: "Balcones de la Plaza Mayor", imageId: id } });
    expect(parseArticle(docToMarkdown(markdownToDoc(body, (key) => `/img/${key}`)))).toEqual(parseArticle(body));
  });

  it("sin forma de mostrar imágenes el editor conserva la marca como texto", () => {
    const line = "![Mapa](imagen:01a2b3c4-0000-7000-8000-000000000002)";

    expect(docToMarkdown(markdownToDoc(line))).toBe(line);
  });
});
