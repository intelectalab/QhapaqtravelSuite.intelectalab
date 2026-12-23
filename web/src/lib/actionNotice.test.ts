import { describe, expect, it } from "vitest";
import { actionNotice } from "./actionNotice";

describe("actionNotice", () => {
  it.each([
    ["Crear cupón", "Se creó correctamente."],
    ["Enviar a Finanzas", "Se envió correctamente."],
    ["Eliminar", "Se eliminó correctamente."],
    ["Emitir", "Se emitió correctamente."],
    ["Convertir en reserva", "Se convirtió correctamente."],
    ["Reabrir", "Se reabrió correctamente."],
    ["Guardar cambios", "Cambios guardados."],
    ["Dar de baja", "Cambios guardados."],
    ["Sí, continuar", "Cambios guardados."],
    ["", "Cambios guardados."],
  ])("describe el resultado de «%s»", (label, expected) => {
    expect(actionNotice(label)).toBe(expected);
  });
});
