import { proxyPdf } from "@/lib/server/download";

export async function GET(_request: Request, { params }: RouteContext<"/operaciones/asignaciones/[id]/hoja-de-ruta">) {
  const { id } = await params;
  return proxyPdf(`/ops/assignments/${encodeURIComponent(id)}/route-sheet`);
}
