import { proxyPdf } from "@/lib/server/download";

export async function GET(_request: Request, { params }: RouteContext<"/operaciones/rooming/[id]/pdf">) {
  const { id } = await params;
  return proxyPdf(`/ops/rooming-lists/${encodeURIComponent(id)}/document?format=pdf`);
}
