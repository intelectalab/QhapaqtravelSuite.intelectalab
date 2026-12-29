import { act, cleanup, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { Reveal } from "./Reveal";

let notify: (entry: { ratio: number; top: number }) => void;
const disconnect = vi.fn();

beforeEach(() => {
  disconnect.mockClear();
  vi.stubGlobal(
    "IntersectionObserver",
    class {
      constructor(callback: IntersectionObserverCallback) {
        notify = ({ ratio, top }) =>
          act(() => callback([{ isIntersecting: ratio > 0, intersectionRatio: ratio, boundingClientRect: { top } } as IntersectionObserverEntry], this as unknown as IntersectionObserver));
      }
      observe() {}
      disconnect = disconnect;
    },
  );
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe("Reveal", () => {
  it("deja visible el contenido hasta que el navegador confirma que está más abajo", () => {
    render(<Reveal>Planes</Reveal>);
    expect(screen.getByText("Planes").dataset.reveal).toBeUndefined();
  });

  it("oculta lo que está más abajo y lo muestra una sola vez al llegar", () => {
    render(<Reveal>Planes</Reveal>);
    notify({ ratio: 0, top: window.innerHeight + 200 });
    expect(screen.getByText("Planes").dataset.reveal).toBe("hidden");
    notify({ ratio: 0.2, top: 400 });
    expect(screen.getByText("Planes").dataset.reveal).toBe("shown");
    expect(disconnect).toHaveBeenCalled();
  });

  it("no toca lo que ya se ve ni lo que quedó arriba", () => {
    render(<Reveal>Planes</Reveal>);
    notify({ ratio: 0, top: -900 });
    expect(screen.getByText("Planes").dataset.reveal).toBeUndefined();
    expect(disconnect).toHaveBeenCalled();
  });

  it("en modo discreto espera la parte pedida sin ocultar el bloque", () => {
    render(
      <Reveal quiet amount={0.35}>
        Salidas
      </Reveal>,
    );
    notify({ ratio: 0.1, top: 600 });
    expect(screen.getByText("Salidas").dataset.reveal).toBe("quiet");
    notify({ ratio: 0.4, top: 400 });
    expect(screen.getByText("Salidas").dataset.reveal).toBe("shown");
  });
});
