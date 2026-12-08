import { apiFile } from "@/lib/server/api";
import { relayFile } from "@/lib/server/download";

export async function GET(request: Request, { params }: RouteContext<"/plataforma/respaldos/copias/[id]/descargar">) {
  const { id } = await params;
  const reason = new URL(request.url).searchParams.get("reason") ?? "";
  return relayFile(await apiFile(`/platform/backups/${encodeURIComponent(id)}/download?reason=${encodeURIComponent(reason)}`, "platform").catch(() => null), "No pudimos descargar la copia.");
}
