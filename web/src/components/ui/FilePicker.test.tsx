import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeAll, describe, expect, it } from "vitest";
import { DateField } from "./DateField";
import { FilePicker } from "./FilePicker";

beforeAll(() => {
  Element.prototype.scrollIntoView = () => {};
});

afterEach(cleanup);

describe("campos obligatorios con mensaje propio", () => {
  it("pide el archivo y retira el aviso al elegirlo", () => {
    const { container } = render(<FilePicker label="Archivo" accept=".csv" formats="CSV" maxKb={100} />);
    const input = container.querySelector<HTMLInputElement>('input[type="file"]')!;
    expect(fireEvent.invalid(input)).toBe(false);
    expect(screen.getByRole("alert")).toHaveTextContent("Elige un archivo.");
    fireEvent.change(input, { target: { files: [new File(["a"], "extracto.csv")] } });
    expect(screen.queryByRole("alert")).toBeNull();
  });

  it("pide la fecha y retira el aviso al escribirla", () => {
    render(<DateField label="Hasta" name="date_to" required />);
    const input = screen.getByTestId("field:date_to");
    expect(fireEvent.invalid(input)).toBe(false);
    expect(screen.getByRole("alert")).toHaveTextContent("Elige una fecha.");
    fireEvent.change(input, { target: { value: "15/12/2026" } });
    expect(screen.queryByRole("alert")).toBeNull();
  });
});
