import type { BookingHotel, LodgingChoice } from "@/lib/site";

export function autoRooms(hotel: BookingHotel, guests: number): LodgingChoice["rooms"] {
  const need = Math.max(1, guests);
  const double = hotel.rooms.find((room) => room.type === "Doble") ?? hotel.rooms.find((room) => room.capacity === 2);
  const single = hotel.rooms.find((room) => room.type === "Simple") ?? hotel.rooms.find((room) => room.capacity === 1);
  if (!double) {
    const room = hotel.rooms[0];
    return room ? [{ type: room.type, qty: Math.max(1, Math.ceil(need / room.capacity)) }] : [];
  }
  const odd = need % 2 === 1;
  const doubles = Math.floor(need / 2) + (odd && !single ? 1 : 0);
  return [...(doubles > 0 ? [{ type: double.type, qty: doubles }] : []), ...(odd && single ? [{ type: single.type, qty: 1 }] : [])];
}
