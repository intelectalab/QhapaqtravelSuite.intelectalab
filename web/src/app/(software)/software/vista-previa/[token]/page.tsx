import { Clock, Eye, Link2Off } from "lucide-react";
import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { BlogLanguages } from "@/components/blog/BlogLanguages";
import { ArticleFigure } from "@/components/ui/ArticleFigure";
import { Badge } from "@/components/ui/Badge";
import { ArticleBody } from "@/features/software/blog/ArticleBody";
import { BLOG_LOCALES, blogLocale } from "@/lib/blog-locales";
import { type BlogPreview, PREVIEW_TOKEN } from "@/lib/blog-preview";
import { formatDateTime } from "@/lib/format";
import { apiFetch } from "@/lib/server/api";
import { blogImageHref } from "@/lib/platform-blog";

export const dynamic = "force-dynamic";

export const metadata: Metadata = { title: "Vista previa del artículo", robots: { index: false, follow: false, nocache: true } };

const STATUS: Record<string, string> = { borrador: "Borrador", en_revision: "En revisión", publicado: "Publicado", archivado: "Archivado" };

function Expired({ message }: { message: string }) {
  return (
    <section className="mx-auto grid max-w-[560px] justify-items-center gap-3 px-5 py-24 text-center">
      <span className="grid h-12 w-12 place-items-center rounded-[14px] bg-surface-2 text-fg-3">
        <Link2Off size={22} />
      </span>
      <h1 className="site-display text-[26px] font-bold tracking-[-0.02em] text-fg">La vista previa ya no está disponible</h1>
      <p className="text-[15px] text-fg-2">{message}</p>
    </section>
  );
}

export default async function PreviewPage({ params, searchParams }: PageProps<"/software/vista-previa/[token]">) {
  const { token } = await params;
  if (!PREVIEW_TOKEN.test(token)) notFound();
  const lang = blogLocale((await searchParams).lang);
  const result = await apiFetch<BlogPreview>(`/public/blog-preview/${token}${lang === "es" ? "" : `?lang=${lang}`}`, { auth: false });
  if (result.status === 404) notFound();
  if (!result.ok || !result.data) return <Expired message={result.error?.message ?? "Pide un enlace nuevo desde la consola."} />;
  const post = result.data;

  return (
    <article lang={BLOG_LOCALES[post.locale].hreflang}>
      <div className="border-b border-line bg-surface">
        <div className="mx-auto flex max-w-[1200px] flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3 text-[13px] text-fg-2 sm:px-8">
          <span className="inline-flex items-center gap-1.5 font-semibold text-fg">
            <Eye size={15} />
            Vista previa del blog de {post.site_label}
          </span>
          <Badge tone={post.status === "publicado" ? "ok" : "warn"}>{STATUS[post.status] ?? post.status}</Badge>
          <span className="inline-flex items-center gap-1.5">
            <Clock size={14} />
            El enlace vence el {formatDateTime(post.expires_at)}
          </span>
          <BlogLanguages path={`/software/vista-previa/${token}`} locales={post.locales} current={post.locale} className="ml-auto" linkClassName="font-semibold text-t1 hover:underline" />
        </div>
      </div>
      <header className="mx-auto max-w-[860px] px-5 pb-8 pt-12 sm:px-8">
        <p className="text-[13px] font-semibold text-fg-3">{[post.category_label, post.city, `${post.words} palabras`].filter(Boolean).join(" · ")}</p>
        <h1 className="site-display mt-3 text-[34px] font-bold leading-[1.06] tracking-[-0.045em] text-fg sm:text-[46px]">
          {post.title} {post.title_accent && <span className="text-t3">{post.title_accent}</span>}
        </h1>
        <p className="mt-5 text-[17px] leading-relaxed text-fg-2">{post.excerpt}</p>
        {post.author && <p className="mt-4 text-[13.5px] text-fg-3">{post.author}</p>}
      </header>
      <div className="mx-auto max-w-[860px] px-5 pb-20 sm:px-8">
        {post.cover && <ArticleFigure src={blogImageHref(post.cover.id)} alt={post.cover.alt ?? post.title} ratio="cover" priority className="mb-10 rounded-[20px]" />}
        {post.body ? <ArticleBody body={post.body} /> : <p className="text-fg-3">El artículo todavía no tiene texto.</p>}
      </div>
    </article>
  );
}
