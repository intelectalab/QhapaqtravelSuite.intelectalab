import type { Metadata } from "next";
import { ProductText } from "@/components/shell/BrandMark";
import { notFound } from "next/navigation";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { BlogTranslationsCard, type PostTranslations } from "@/features/platform/blog/BlogLanguagesCard";
import { KipuPostEditor, ShowcasePostEditor } from "@/features/platform/blog/PlatformPostEditor";
import type { PostsOverview } from "@/lib/landing-content";
import { BLOG_SITES, type BlogSiteKey } from "@/lib/platform-blog";
import { rlPath } from "@/lib/rutas-libres";
import { platformGet } from "@/lib/server/platform";
import { rlBase } from "@/lib/server/rutas-libres";
import type { PostsOverview as ShowcasePostsOverview } from "@/lib/vitrina";

export const metadata: Metadata = { title: "Artículo del blog" };

const isSite = (value: string): value is BlogSiteKey => value in BLOG_SITES;

const translationsOf = (site: BlogSiteKey, id: string) => platformGet<PostTranslations>(`/blog/${site}/posts/${encodeURIComponent(id)}/translations`);

export default async function PlatformPostPage({ params }: PageProps<"/plataforma/blog/[sitio]/[id]">) {
  const { sitio, id } = await params;
  if (!isSite(sitio)) notFound();
  const site = BLOG_SITES[sitio];
  const creating = id === "nuevo";
  const back = { href: site.list, label: "Blog" };
  const info = <InfoTip>El texto se guarda con su formato: subtítulos, listas, citas, enlaces y negritas se ven igual en el blog público. Publicar usa la última versión guardada.</InfoTip>;

  if (sitio === "kipucontrol") {
    const overview = await platformGet<PostsOverview>(site.api);
    const post = creating ? undefined : overview.items.find((item) => item.id === id);
    if (!creating && !post) notFound();
    return (
      <>
        <PageHeader back={back} title={post ? "Artículo del blog" : "Nuevo artículo"} subtitle={<ProductText text={`Blog de ${site.label}`} />} info={info} />
        <KipuPostEditor overview={overview} post={post} />
        {post && <BlogTranslationsCard site={sitio} id={post.id} data={await translationsOf(sitio, post.id)} />}
      </>
    );
  }

  const [overview, base] = await Promise.all([platformGet<ShowcasePostsOverview>(site.api), rlBase()]);
  const post = creating ? undefined : overview.items.find((item) => item.id === id);
  if (!creating && !post) notFound();
  return (
    <>
      <PageHeader back={back} title={post ? "Artículo del blog" : "Nuevo artículo"} subtitle={<ProductText text={`Blog de ${site.label}`} />} info={info} />
      <ShowcasePostEditor overview={overview} post={post} publicHref={post ? rlPath(base, `/blog/${post.slug}`) : null} />
      {post && <BlogTranslationsCard site={sitio} id={post.id} data={await translationsOf(sitio, post.id)} />}
    </>
  );
}
