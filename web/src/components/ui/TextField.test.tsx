import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { useState } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { TextField } from "./TextField";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

function Duration() {
  const [value, setValue] = useState(1);
  return (
    <>
      <TextField label="Duración" name="duration_value" type="number" min={1} value={value} onChange={(event) => setValue(event.target.value === "" ? 0 : Number(event.target.value))} />
      <output data-testid="guardado">{value}</output>
    </>
  );
}

function Cost() {
  const [value, setValue] = useState("120.00");
  return <TextField label="Costo" name="cost" type="number" min={0} step="0.01" value={value} onChange={(event) => setValue(event.target.value)} />;
}

const field = (name: string) => screen.getByTestId(`field:${name}`) as HTMLInputElement;

describe("campo numérico", () => {
  it("se puede dejar vacío mientras se escribe aunque el valor guardado sea 0", () => {
    render(<Duration />);
    const input = field("duration_value");
    fireEvent.focus(input);
    fireEvent.change(input, { target: { value: "" } });
    expect(input.value).toBe("");
    expect(screen.getByTestId("guardado")).toHaveTextContent("0");
    fireEvent.change(input, { target: { value: "1" } });
    expect(input.value).toBe("1");
    expect(screen.getByTestId("guardado")).toHaveTextContent("1");
  });

  it("al salir del campo vacío muestra el valor que quedó guardado", () => {
    render(<Duration />);
    const input = field("duration_value");
    fireEvent.focus(input);
    fireEvent.change(input, { target: { value: "" } });
    fireEvent.blur(input);
    expect(input.value).toBe("0");
  });

  it("selecciona el valor precargado al entrar para que lo escrito lo reemplace", () => {
    const select = vi.spyOn(HTMLInputElement.prototype, "select");
    render(<Cost />);
    const input = field("cost");
    fireEvent.focus(input);
    expect(select).toHaveBeenCalledTimes(1);
    expect(select.mock.contexts[0]).toBe(input);
    const mouseUp = new MouseEvent("mouseup", { bubbles: true, cancelable: true });
    input.dispatchEvent(mouseUp);
    expect(mouseUp.defaultPrevented).toBe(true);
    const secondMouseUp = new MouseEvent("mouseup", { bubbles: true, cancelable: true });
    input.dispatchEvent(secondMouseUp);
    expect(secondMouseUp.defaultPrevented).toBe(false);
  });

  it("muestra los decimales con punto como el resto de la app", () => {
    render(<TextField label="Monto" name="amount" type="number" step="0.01" defaultValue="1155.34" />);
    expect(field("amount")).toHaveAttribute("lang", "en");
    expect(field("amount").value).toBe("1155.34");
  });

  it("no toca los campos de texto comunes", () => {
    const select = vi.spyOn(HTMLInputElement.prototype, "select");
    render(<TextField label="Nombre" name="name" value="Valle" onChange={() => undefined} />);
    fireEvent.focus(field("name"));
    expect(select).not.toHaveBeenCalled();
  });
});
