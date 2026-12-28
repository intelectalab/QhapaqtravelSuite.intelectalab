import { beforeEach, describe, expect, it, vi } from "vitest";

const headers = vi.fn();
vi.mock("server-only", () => ({}));
vi.mock("next/headers", () => ({ headers: () => headers() }));

import { visitorHeaders } from "./visitor";

describe("visitorHeaders", () => {
  beforeEach(() => headers.mockReset());

  it("pasa a la API la dirección de cada visitante", async () => {
    headers.mockResolvedValueOnce(new Headers({ "x-forwarded-for": "203.0.113.10", "x-real-ip": "10.0.0.1" }));
    expect(await visitorHeaders()).toEqual({ "X-Forwarded-For": "203.0.113.10" });
    headers.mockResolvedValueOnce(new Headers({ "x-real-ip": "198.51.100.20" }));
    expect(await visitorHeaders()).toEqual({ "X-Forwarded-For": "198.51.100.20" });
  });

  it("no envía nada sin dirección ni fuera de una solicitud", async () => {
    headers.mockResolvedValueOnce(new Headers());
    expect(await visitorHeaders()).toEqual({});
    headers.mockRejectedValueOnce(new Error("fuera de una solicitud"));
    expect(await visitorHeaders()).toEqual({});
  });
});
