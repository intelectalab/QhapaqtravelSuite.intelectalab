import { describe, expect, it, vi } from "vitest";

vi.mock("@/app/(sitio)/sitio/[agencia]/actions", () => ({}));

import { fromPrice } from "./ProductBooking";

describe("fromPrice", () => {
  const product = { from: { amount: 100, currency: "USD" }, list: 120, from_local: { PEN: { amount: 382.5, currency: "PEN", list: 459 } } };

  it("usa el precio de la moneda elegida con su precio de lista", () => {
    expect(fromPrice(product, "PEN")).toEqual({ amount: 382.5, currency: "PEN", list: 459 });
  });

  it("conserva la tarifa si no se eligió moneda o no hay precio en ella", () => {
    expect(fromPrice(product, undefined)).toEqual({ amount: 100, currency: "USD", list: 120 });
    expect(fromPrice({ ...product, from_local: undefined }, "PEN")).toEqual({ amount: 100, currency: "USD", list: 120 });
    expect(fromPrice({ ...product, from: null, from_local: undefined }, "PEN")).toBeNull();
  });
});
