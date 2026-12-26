import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { EMPTY_CONTENT, SITE_CATALOG } from "@/features/software/content/site-content";
import { SectionFields } from "./SectionFields";

vi.mock("@/app/plataforma/(consola)/personalizacion/web-actions", () => ({ uploadLandingPhoto: vi.fn() }));
vi.mock("@/app/(backoffice)/admin/personalizacion/actions", () => ({ deleteSiteImage: vi.fn(), uploadSiteImage: vi.fn() }));

afterEach(cleanup);

function open(pageKey: string, sectionKey: string, errors: Record<string, string> = {}) {
  const page = SITE_CATALOG.pages.find((item) => item.key === pageKey)!;
  const section = page.sections.find((item) => item.key === sectionKey)!;
  const { container } = render(<SectionFields page={page} section={section} content={EMPTY_CONTENT} errors={errors} />);
  return () => JSON.parse(container.querySelector<HTMLInputElement>('input[name="values"]')!.value);
}

describe("editor de secciones de la web pública", () => {
  it("parte del contenido original y envía lo que se escribe", () => {
    const values = open("inicio", "destinos");
    expect(values().lista).toHaveLength(6);
    fireEvent.change(screen.getByLabelText("Título"), { target: { value: "Destinos" } });
    expect(values().titulo).toBe("Destinos");
  });

  it("agrega, ordena y quita elementos de una lista libre", () => {
    const values = open("inicio", "destinos");
    fireEvent.click(screen.getByTestId("field:values.lista:add"));
    expect(values().lista).toHaveLength(7);
    fireEvent.click(screen.getByLabelText("Bajar Paracas"));
    expect(values().lista[1].name).toBe("Paracas");
    fireEvent.click(screen.getByLabelText("Quitar Huaraz"));
    expect(values().lista.map((row: { name: string }) => row.name)).not.toContain("Huaraz");
  });

  it("una lista fija no se agranda y el error abre el elemento que falla", () => {
    open("agencias", "tipos", { "values.lista.1.pitch": "Escribe «Texto»." });
    expect(screen.queryByTestId("field:values.lista:add")).toBeNull();
    expect(screen.queryByLabelText("Quitar Operador turístico")).toBeNull();
    expect(screen.getByText("Escribe «Texto».")).toBeTruthy();
  });
});
