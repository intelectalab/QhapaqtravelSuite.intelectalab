import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { AgencyPostEditor } from "@/features/channels/AgencyBlog";
import { CMS_ARTICLE, type CmsOverview, type CmsPreview } from "@/lib/channels";
import { apiFetch } from "@/lib/server/api";
import { getResource } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Artículo del blog" };

async function publicPath(code: string, slug: string): Promise<string | null> {
  const result = await apiFetch<CmsPreview>(`/cms/contents/${encodeURIComponent(code)}/preview`, { method: "POST", body: {} });
  const subdomain = result.ok ? result.data?.serp.url.split(".")[0] : null;
  return subdomain ? `/sitio/${subdomain}/blog/${slug}` : null;
}

export default async function AgencyPostPage({ params }: PageProps<"/canales/blog/[code]">) {
  const { code } = await params;
  const overview = await getResource<CmsOverview>(`/cms/contents?filter[type]=${encodeURIComponent(CMS_ARTICLE)}`, "No pudimos cargar el artículo.");
  const back = { href: "/canales/blog", label: "Blog" };

  if (!overview) {
    return <PageHeader back={back} title="Artículo del blog" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  const creating = code === "nuevo";
  const post = creating ? undefined : overview.items.find((item) => item.code === code);
  if (!creating && !post) notFound();
  const href = post?.status === "publicado" ? await publicPath(post.code, post.slug) : null;

  return (
    <>
      <PageHeader back={back} title={post ? "Artículo del blog" : "Nuevo artículo"} subtitle={post ? `${post.code} · ${post.author}` : "Se guarda como borrador y luego lo envías a revisión."} info={<InfoTip>El texto se guarda con su formato: subtítulos, listas, citas, enlaces y negritas se ven igual en tu sitio. Si el artículo está publicado, los cambios se ven al guardar.</InfoTip>} />
      <AgencyPostEditor overview={overview} post={post} publicHref={href} />
    </>
  );
}
