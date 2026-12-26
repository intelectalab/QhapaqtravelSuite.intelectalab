import { ArrowLeft, BadgeCheck } from "lucide-react";
import { currentProduct } from "@/lib/server/brand";
import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Button } from "@/components/ui/Button";
import { Faq } from "@/features/software/Faq";
import { DemoTourButton } from "@/features/software/DemoTour";
import { ArticleFigure } from "@/components/ui/ArticleFigure";
import { ArticleBody } from "@/features/software/blog/ArticleBody";
import { blogImageHref } from "@/lib/platform-blog";
import { ArticleOutline } from "@/features/software/blog/ArticleProgress";
import { AuthorAvatar, PostCard, PostMeta } from "@/features/software/blog/BlogCards";
import { getLandingSite } from "@/features/software/content/server";
import type { SectionContent } from "@/features/software/content/site-content";
import type { LandingPhoto } from "@/features/software/home/photos";
import { CommentThread } from "@/features/software/blog/CommentThread";
import { breadcrumbNode, faqNode, StructuredData } from "@/features/site/StructuredData";
import { TRIAL_HREF } from "@/lib/software";
import { articleOutline, BLOG_BASE, blogHref } from "@/lib/landing-content";
import { BlogLanguages } from "@/components/blog/BlogLanguages";
import { BLOG_LOCALES, blogAlternates, blogLocale, localizedBlogUrl } from "@/lib/blog-locales";
import { getBlogPost, softwareOrigin } from "@/lib/server/landing-content";

type Params = Promise<{ slug: string }>;

type Search = Promise<Record<string, string | string[] | undefined>>;

export async function generateMetadata({ params, searchParams }: { params: Params; searchParams: Search }): Promise<Metadata> {
  const { slug } = await params;
  const post = await getBlogPost(slug, blogLocale((await searchParams).lang));
  if (!post) return { title: "Artículo no encontrado" };
  const url = `${await softwareOrigin()}${post.href}`;
  return {
    title: post.title,
    description: post.excerpt,
    keywords: [post.keyword],
    alternates: blogAlternates(url, post.locales, post.locale),
    openGraph: { type: "article", title: post.title, description: post.excerpt, url: localizedBlogUrl(url, post.locale ?? "es"), publishedTime: post.published_at, authors: [post.author] },
  };
}

function InlineCta({ content }: { content: SectionContent }) {
  return (
    <aside className="my-9 rounded-[6px] bg-[#023577] p-6 text-white">
      <p className="text-[20px] font-semibold leading-snug">{content.text("titulo")}</p>
      <p className="mt-1.5 text-[16px] text-white/85">{content.text("texto")}</p>
      <div className="mt-4 flex flex-wrap gap-3">
        <Button href={TRIAL_HREF} className="h-11 rounded-[6px]! bg-white! px-5 text-[15px] text-[#023577]!">
          {content.text("boton")}
        </Button>
        <DemoTourButton tone="dark" label={content.text("recorrido")} className="h-11" />
      </div>
    </aside>
  );
}

export default async function BlogPostPage({ params, searchParams }: { params: Params; searchParams: Search }) {
  const [product, site] = await Promise.all([currentProduct(), getLandingSite()]);
  const covers = site.section("blog", "respaldo").rows<{ photo: LandingPhoto }>("fotos").map((row) => row.photo);
  const { slug } = await params;
  const post = await getBlogPost(slug, blogLocale((await searchParams).lang));
  if (!post) notFound();
  const origin = await softwareOrigin();
  const locale = post.locale ?? "es";
  const url = localizedBlogUrl(`${origin}${post.href}`, locale);
  const outline = [...articleOutline(post.body), ...(post.faq.length > 0 ? [{ id: "preguntas", text: "Preguntas frecuentes" }] : []), { id: "comentarios", text: "Comentarios" }];
  const categoryHref = post.category ? blogHref({ category: post.category }) : BLOG_BASE;

  return (
    <article lang={BLOG_LOCALES[locale].hreflang}>
      <header className="border-b border-line bg-surface">
        <div className="mx-auto max-w-[1152px] px-5 py-9 sm:px-8 sm:py-11">
          <nav aria-label="Ruta" className="flex flex-wrap items-center gap-2 text-[15px] text-fg-3">
            <Link href={BLOG_BASE} className="inline-flex items-center gap-1.5 font-semibold text-fg-2 transition hover:text-fg">
              <ArrowLeft size={15} />
              Blog
            </Link>
            {post.category_label && (
              <>
                <span aria-hidden>/</span>
                <Link href={categoryHref} className="font-semibold text-fg-2 hover:text-fg">
                  {post.category_label}
                </Link>
              </>
            )}
          </nav>
          <h1 className="mt-5 max-w-[24ch] text-[31px] leading-[1.17] text-title sm:text-[40px]">
            {post.title} {post.title_accent}
          </h1>
          <p className="mt-5 max-w-3xl text-[17px] leading-relaxed text-fg-2">{post.excerpt}</p>
          <BlogLanguages path={post.href} locales={post.locales} current={locale} className="mt-4 text-fg-3" linkClassName="font-semibold text-t1 hover:underline" />
          <div className="mt-7 flex flex-wrap items-center gap-x-6 gap-y-3">
            <span className="flex items-center gap-3">
              <AuthorAvatar name={post.author} size={42} />
              <span>
                <b className="flex items-center gap-1.5 text-[15px] text-fg">
                  {post.author}
                  <BadgeCheck size={15} className="text-t1" aria-label="Autor verificado" />
                </b>
                {post.author_role && <span className="text-[15px] text-fg-3">{post.author_role}</span>}
              </span>
            </span>
            <PostMeta card={post} />
          </div>
        </div>
      </header>

      <div className="mx-auto grid max-w-[1152px] gap-12 px-5 py-10 sm:px-8 sm:py-12 lg:grid-cols-[minmax(0,1fr)_300px]">
        <div id="articulo" className="min-w-0 max-w-[740px]">
          {post.cover && <ArticleFigure src={blogImageHref(post.cover.id)} alt={post.cover.alt ?? post.title} ratio="cover" priority className="mb-10 rounded-[6px]" />}
          <ArticleBody body={post.body} after={{ index: 2, node: <InlineCta content={site.section("blog", "articulo")} /> }} />
          {post.faq.length > 0 && (
            <section id="preguntas" aria-labelledby="preguntas-titulo" className="mt-14 scroll-mt-28">
              <h2 id="preguntas-titulo" className="mb-5 text-[25px] text-title">
                Preguntas frecuentes
              </h2>
              <Faq items={post.faq.map((item) => ({ question: item.q, answer: item.a }))} />
            </section>
          )}
          <div className="mt-14 flex gap-4 rounded-[6px] border border-line bg-surface p-5">
            <AuthorAvatar name={post.author} size={48} />
            <div>
              <p className="text-[15px] font-semibold text-fg">Sobre {post.author}</p>
              <p className="mt-1 text-[15px] leading-relaxed text-fg-2">{post.author_role ? `${post.author_role}. ` : ""}Escribe sobre ventas, operación y gestión para agencias de viaje del Perú.</p>
            </div>
          </div>
          <div className="mt-14">
            <CommentThread slug={post.slug} comments={post.comments} count={post.comment_count} open={post.allow_comments} />
          </div>
        </div>
        <aside className="hidden lg:block">
          <div className="sticky top-24 grid gap-4">
            <ArticleOutline slug={post.slug} outline={outline} targetId="articulo" useful={post.useful} />
            <Link href="/software/contacto?tipo=demo" className="border-t border-line pt-4 text-[15px] leading-snug text-fg-2">
              <b className="block font-semibold text-accent underline decoration-1 underline-offset-4">¿Lo vemos con tus viajes?</b>
              Agenda una demo de 30 minutos.
            </Link>
          </div>
        </aside>
      </div>

      {post.related.length > 0 && (
        <section className="border-t border-line bg-surface py-12 sm:py-14">
          <div className="mx-auto max-w-[1152px] px-5 sm:px-8">
            <h2 className="text-[25px] text-title">Sigue leyendo</h2>
            <div className="mt-8 grid gap-5 md:grid-cols-3">
              {post.related.map((card, index) => (
                <PostCard key={card.id} card={card} covers={covers} position={index} />
              ))}
            </div>
          </div>
        </section>
      )}

      <StructuredData
        data={[
          {
            "@context": "https://schema.org",
            "@type": "BlogPosting",
            headline: post.title,
            description: post.excerpt,
            keywords: post.keyword,
            url,
            mainEntityOfPage: url,
            datePublished: post.published_at,
            author: { "@type": "Person", name: post.author, jobTitle: post.author_role ?? undefined },
            publisher: { "@type": "Organization", name: product.name, url: origin },
            commentCount: post.comment_count,
          },
          breadcrumbNode([{ name: "Blog", url: `${origin}${BLOG_BASE}` }, ...(post.category_label ? [{ name: post.category_label, url: `${origin}${categoryHref}` }] : []), { name: post.title, url }]),
          ...[faqNode(post.faq)].filter((node): node is Record<string, unknown> => node !== null),
        ]}
      />
    </article>
  );
}
