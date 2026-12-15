import { proxyPdf } from "@/lib/server/download";

export async function GET(_request: Request, { params }: RouteContext<"/agencia/marca-blanca/itinerario/[code]">) {
  const { code } = await params;
  return proxyPdf(`/b2b/white-label/reservations/${encodeURIComponent(code)}/itinerary.pdf`);
}
