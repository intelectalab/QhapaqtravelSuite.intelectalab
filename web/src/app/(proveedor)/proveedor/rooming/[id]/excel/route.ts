import { apiFile } from "@/lib/server/api";
import { relayFile } from "@/lib/server/download";

export async function GET(_request: Request, { params }: RouteContext<"/proveedor/rooming/[id]/excel">) {
  const { id } = await params;
  return relayFile(await apiFile(`/supplier/rooming-lists/${encodeURIComponent(id)}/export`).catch(() => null), "No pudimos preparar el Excel de la lista de habitaciones.");
}
