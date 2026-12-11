import { publicBlogImage } from "@/lib/server/image-proxy";

export async function GET(_request: Request, { params }: RouteContext<"/software/blog/imagen/[id]">) {
  return publicBlogImage((await params).id);
}
