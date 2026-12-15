import { describe, expect, it } from "vitest";
import { chatBlocks, chatTranscript, chatVisible, questionsLeft, whatsappLink, type ChatTurn } from "./landing-chat";

const turns: ChatTurn[] = [
  { role: "assistant", text: "Hola, soy Kipu." },
  { role: "user", text: "¿Cuánto cuesta  Starter?" },
  { role: "assistant", text: "Starter cuesta S/ 490 al mes." },
  { role: "user", text: "Quiero una demo" },
];

describe("chatVisible", () => {
  it("muestra a Kipu en el inicio y en las páginas del software, salvo el alta y la bienvenida", () => {
    expect(chatVisible("/")).toBe(true);
    expect(chatVisible("/software/planes")).toBe(true);
    expect(chatVisible("/software/blog/guia-sunat")).toBe(true);
    expect(chatVisible("/software/suscribirse")).toBe(false);
    expect(chatVisible("/software/suscribirse/starter/anual")).toBe(false);
    expect(chatVisible("/software/bienvenido/abc")).toBe(false);
    expect(chatVisible("/vitrina")).toBe(false);
    expect(chatVisible("/softwarex")).toBe(false);
    expect(chatVisible(null)).toBe(false);
  });
});

describe("chatBlocks", () => {
  it("agrupa las líneas con guion en listas y descarta las vacías", () => {
    expect(chatBlocks("Estos son los planes:\n- Starter: S/ 490\n- Professional: S/ 1,190\n\nPrecios sin IGV.")).toEqual([
      { kind: "text", text: "Estos son los planes:" },
      { kind: "list", items: ["Starter: S/ 490", "Professional: S/ 1,190"] },
      { kind: "text", text: "Precios sin IGV." },
    ]);
  });
});

describe("chatTranscript", () => {
  it("rotula cada turno y recorta desde el inicio cuando excede el máximo", () => {
    expect(chatTranscript(turns, "Kipu")).toBe("Kipu: Hola, soy Kipu.\nVisitante: ¿Cuánto cuesta Starter?\nKipu: Starter cuesta S/ 490 al mes.\nVisitante: Quiero una demo");
    expect(chatTranscript(turns, "Kipu", 40)).toBe("Visitante: Quiero una demo");
  });
});

describe("whatsappLink", () => {
  it("arma el enlace con el número limpio y el resumen de las preguntas", () => {
    const link = whatsappLink("+51 987-654-321", turns, "KipuControl");
    expect(link.startsWith("https://wa.me/51987654321?text=")).toBe(true);
    expect(decodeURIComponent(link.split("text=")[1] ?? "")).toBe("Hola, vengo del chat de KipuControl.\nConsulté:\n- ¿Cuánto cuesta Starter?\n- Quiero una demo");
  });
});

describe("questionsLeft", () => {
  it("cuenta solo las preguntas del visitante", () => {
    expect(questionsLeft(turns, 12)).toBe(10);
    expect(questionsLeft(turns, 1)).toBe(0);
  });
});
