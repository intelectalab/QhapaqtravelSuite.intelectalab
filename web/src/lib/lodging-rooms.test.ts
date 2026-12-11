import { describe, expect, it } from "vitest";
import type { BookingHotel } from "@/lib/site";
import { autoRooms } from "./lodging-rooms";

const hotel = (rooms: { type: string; capacity: number; price: string }[]) => ({ id: "H1", name: "Hotel", rooms }) as unknown as BookingHotel;
const full = hotel([{ type: "Simple", capacity: 1, price: "90" }, { type: "Doble", capacity: 2, price: "120" }, { type: "Triple", capacity: 3, price: "150" }]);

describe("autoRooms", () => {
  it("reparte en dobles y agrega una simple cuando el grupo es impar", () => {
    expect(autoRooms(full, 5)).toEqual([{ type: "Doble", qty: 2 }, { type: "Simple", qty: 1 }]);
    expect(autoRooms(full, 4)).toEqual([{ type: "Doble", qty: 2 }]);
    expect(autoRooms(full, 1)).toEqual([{ type: "Simple", qty: 1 }]);
  });

  it("sin habitación simple suma una doble más y sin doble usa la primera habitación", () => {
    expect(autoRooms(hotel([{ type: "Doble", capacity: 2, price: "120" }]), 3)).toEqual([{ type: "Doble", qty: 2 }]);
    expect(autoRooms(hotel([{ type: "Triple", capacity: 3, price: "150" }]), 4)).toEqual([{ type: "Triple", qty: 2 }]);
  });
});
