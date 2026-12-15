import "@testing-library/jest-dom/vitest";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { FormError } from "@/features/auth/AuthForms";
import { errorHelpOf, type ErrorHelp } from "@/lib/help";
import { ErrorHelpLink } from "./ErrorHelpLink";

const LEADS_HELP: ErrorHelp = {
  slug: "crm-leads",
  title: "Leads",
  audience: "agency",
  label: "Por qué ocurre esto",
  section: { kind: "faq", index: 1, title: "¿Por qué no puedo marcarlo como calificado?" },
};

const ARTICLE = {
  slug: "crm-leads",
  module: "Comercial · CRM",
  summary: "Registra y califica a las personas interesadas en viajar.",
  steps: [{ title: "Registra el lead", text: "Completa los datos de contacto." }],
  faqs: [
    { question: "¿Por qué no veo todos los leads?", answer: "Ves los de tu cartera." },
    { question: "¿Por qué no puedo marcarlo como calificado?", answer: "El puntaje BANT debe ser 50 o más." },
  ],
};

function stubArticle() {
  const fetchMock = vi.fn(async () => new Response(JSON.stringify(ARTICLE), { status: 200, headers: { "content-type": "application/json" } }));
  vi.stubGlobal("fetch", fetchMock);
  return fetchMock;
}

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe("FormError con ayuda de la regla", () => {
  it("sin artículo se ve exactamente como hoy", () => {
    const { container } = render(<FormError message="El puntaje BANT es 30; para calificar el lead debe ser 50 o más." />);
    const alert = screen.getByTestId("form-error");
    expect(alert.tagName).toBe("P");
    expect(alert).toHaveTextContent("El puntaje BANT es 30; para calificar el lead debe ser 50 o más.");
    expect(screen.queryByTestId("error-help-link")).toBeNull();
    const plain = container.innerHTML;
    cleanup();
    const again = render(<FormError message="El puntaje BANT es 30; para calificar el lead debe ser 50 o más." help={null} />);
    expect(again.container.innerHTML).toBe(plain);
  });

  it("con artículo muestra el enlace junto al mensaje", () => {
    render(<FormError message="El puntaje BANT es 30; para calificar el lead debe ser 50 o más." help={LEADS_HELP} />);
    const alert = screen.getByTestId("form-error");
    expect(alert).toHaveAttribute("role", "alert");
    expect(alert).toHaveTextContent("para calificar el lead");
    const link = screen.getByTestId("error-help-link");
    expect(alert).toContainElement(link);
    expect(link).toHaveTextContent("Por qué ocurre esto");
    expect(link).toHaveAttribute("type", "button");
  });

  it("sin ayuda o sin mensaje no pinta nada", () => {
    const { container } = render(
      <>
        <ErrorHelpLink help={null} />
        <ErrorHelpLink help={undefined} />
        <FormError message={null} help={LEADS_HELP} />
      </>,
    );
    expect(container).toBeEmptyDOMElement();
  });
});

describe("ErrorHelpLink", () => {
  it("abre el panel de ayuda con el artículo y su sección destacada", async () => {
    const fetchMock = stubArticle();
    render(<ErrorHelpLink help={LEADS_HELP} />);
    fireEvent.click(screen.getByTestId("error-help-link"));

    const panel = await screen.findByTestId("error-help-panel");
    expect(panel).toHaveAttribute("data-slug", "crm-leads");
    expect(fetchMock).toHaveBeenCalledWith("/ayuda/articulo?slug=crm-leads", expect.objectContaining({ cache: "no-store" }));
    expect(screen.getByTestId("error-help-section")).toHaveTextContent("¿Por qué no puedo marcarlo como calificado?");
    await waitFor(() => expect(screen.getByText("El puntaje BANT debe ser 50 o más.")).toBeInTheDocument());
    const focused = panel.querySelector('[data-focused="true"]');
    expect(focused).toHaveTextContent("¿Por qué no puedo marcarlo como calificado?");
    expect(focused?.querySelector("button")).toHaveAttribute("aria-expanded", "true");
    expect(screen.getByTestId("error-help-center")).toHaveAttribute("href", "/ayuda/crm-leads");
  });

  it("la ayuda de la consola usa el centro de ayuda de la plataforma", async () => {
    const fetchMock = stubArticle();
    render(<ErrorHelpLink help={{ ...LEADS_HELP, slug: "plataforma-planes", audience: "platform", section: null }} />);
    fireEvent.click(screen.getByTestId("error-help-link"));

    await screen.findByTestId("error-help-panel");
    expect(fetchMock).toHaveBeenCalledWith("/plataforma/ayuda/articulo?slug=plataforma-planes", expect.anything());
    expect(screen.queryByTestId("error-help-section")).toBeNull();
    expect(screen.getByTestId("error-help-center")).toHaveAttribute("href", "/plataforma/ayuda/plataforma-planes");
  });

  it("si el artículo no carga deja el acceso al centro de ayuda", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => new Response("", { status: 404 })));
    render(<ErrorHelpLink help={LEADS_HELP} />);
    fireEvent.click(screen.getByTestId("error-help-link"));

    expect(await screen.findByText("No pudimos cargar el artículo. Ábrelo en el centro de ayuda.")).toBeInTheDocument();
    expect(screen.getByTestId("error-help-center")).toHaveAttribute("href", "/ayuda/crm-leads");
  });
});

describe("errorHelpOf", () => {
  it("acepta la ayuda que manda la API", () => {
    expect(errorHelpOf(LEADS_HELP)).toEqual(LEADS_HELP);
    expect(errorHelpOf({ ...LEADS_HELP, section: null })).toEqual({ ...LEADS_HELP, section: null });
  });

  it("ignora lo que no tiene forma de ayuda sin romper el error", () => {
    expect(errorHelpOf(undefined)).toBeNull();
    expect(errorHelpOf(null)).toBeNull();
    expect(errorHelpOf("crm-leads")).toBeNull();
    expect(errorHelpOf({ ...LEADS_HELP, slug: "" })).toBeNull();
    expect(errorHelpOf({ ...LEADS_HELP, label: 3 })).toBeNull();
    expect(errorHelpOf({ ...LEADS_HELP, section: { kind: "tabla", index: 1, title: "x" } })?.section).toBeNull();
    expect(errorHelpOf({ ...LEADS_HELP, section: { kind: "faq", index: -1, title: "x" } })?.section).toBeNull();
    expect(errorHelpOf({ ...LEADS_HELP, audience: "otra" })?.audience).toBe("agency");
  });
});
