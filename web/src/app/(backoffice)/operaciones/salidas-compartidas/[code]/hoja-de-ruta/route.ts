import { proxyPdf } from "@/lib/server/download";

export async function GET(_request: Request, { params }: RouteContext<"/operaciones/salidas-compartidas/[code]/hoja-de-ruta">) {
  const { code } = await params;
  return proxyPdf(`/ops/shared-departures/${encodeURIComponent(code)}/route-sheet`);
}
