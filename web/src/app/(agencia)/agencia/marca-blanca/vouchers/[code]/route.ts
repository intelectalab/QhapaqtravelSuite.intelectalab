import { proxyPdf } from "@/lib/server/download";

export async function GET(_request: Request, { params }: RouteContext<"/agencia/marca-blanca/vouchers/[code]">) {
  const { code } = await params;
  return proxyPdf(`/b2b/white-label/vouchers/${encodeURIComponent(code)}/pdf`);
}
