import "@testing-library/jest-dom/vitest";
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { Ratio } from "@/features/reports/ReportBlocks";
import { KpiTile } from "./KpiTile";

afterEach(cleanup);

describe("tarjetas de Reportes con su origen", () => {
  it("la tarjeta de KPI muestra el botón «De dónde sale» cuando trae origen", () => {
    render(<KpiTile label="Margen bruto" value="32 %" note="S/ 118.6k vendidos de jul a dic" info={<p>Venta sin IGV menos costo.</p>} />);
    expect(screen.getByRole("button", { name: "De dónde sale: Margen bruto" })).toBeInTheDocument();
    expect(screen.getByText("S/ 118.6k vendidos de jul a dic")).toBeInTheDocument();
  });

  it("sin origen no dibuja el botón", () => {
    render(<KpiTile label="Reservas" value={12} />);
    expect(screen.queryByRole("button")).not.toBeInTheDocument();
  });

  it("las tasas también llevan su origen", () => {
    render(<Ratio label="Cobranza" value={80} note="S/ 8 000 cobrados de S/ 10 000" tone="t1" info={<p>Cobrado entre emitido.</p>} />);
    expect(screen.getByRole("button", { name: "De dónde sale: Cobranza" })).toBeInTheDocument();
  });
});
