import { agencyBlogImage } from "@/lib/server/image-proxy";

export async function GET(_request: Request, { params }: RouteContext<"/canales/blog/imagen/[id]">) {
  return agencyBlogImage((await params).id);
}
