import { apiFile } from "@/lib/server/api";
import { relayFile } from "@/lib/server/download";

export async function GET(_request: Request, { params }: RouteContext<"/plataforma/respaldos/extracciones/[id]/descargar">) {
  const { id } = await params;
  return relayFile(await apiFile(`/platform/backups/extractions/${encodeURIComponent(id)}/download`, "platform").catch(() => null), "No pudimos descargar la extracción.");
}
