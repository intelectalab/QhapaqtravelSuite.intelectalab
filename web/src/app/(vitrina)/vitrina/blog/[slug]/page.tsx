import { ArrowLeft } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { ArticleFigure } from "@/components/ui/ArticleFigure";
import { BlogLanguages } from "@/components/blog/BlogLanguages";
import { RichText } from "@/components/ui/RichText";
import { BLOG_LOCALES, blogAlternates, blogLocale, localizedBlogUrl } from "@/lib/blog-locales";
import { StructuredData } from "@/features/site/StructuredData";
import { Cover, TourCard } from "@/features/rutas-libres/Cards";
import { PayloadArticle } from "@/features/rutas-libres/PayloadArticle";
import { Crumbs } from "@/features/rutas-libres/Shell";
import { mediaOf, mediaUrl, tourSlugs } from "@/lib/payload-blog";
import { formatDate } from "@/lib/format";
import { cityName, readMinutes, rlPath } from "@/lib/rutas-libres";
import { getListingsBySlug } from "@/lib/server/payload-blog";
import { getRlArticle, getRlOverview, rlBase, rlOrigin } from "@/lib/server/rutas-libres";

export async function generateMetadata({ params, searchParams }: PageProps<"/vitrina/blog/[slug]">): Promise<Metadata> {
  const { slug } = await params;
  const [{ post, payload }, origin] = await Promise.all([getRlArticle(slug, blogLocale((await searchParams).lang)), rlOrigin()]);
  if (payload) {
    const title = payload.meta?.title || payload.title;
    const description = payload.meta?.description || payload.excerpt;
    const image = mediaUrl(mediaOf(payload.meta?.image ?? payload.heroImage), "og");
    return { title: { absolute: title }, description, keywords: payload.focusKeyword ? [payload.focusKeyword] : undefined, robots: payload.noindex ? { index: false, follow: true } : undefined, alternates: { canonical: payload.canonicalUrl || `${origin}/blog/${payload.slug}` }, openGraph: { title: payload.meta?.ogTitle || title, description, type: "article", publishedTime: payload.publishedAt ?? undefined, modifiedTime: payload.updatedAt, images: image ? [image] : undefined } };
  }
  return { title: post.title, description: post.excerpt, keywords: [post.focus_keyword], alternates: blogAlternates(`${origin}/blog/${post.slug}`, post.locales, post.locale), openGraph: { title: post.title, description: post.excerpt, type: "article", locale: BLOG_LOCALES[post.locale ?? "es"].hreflang, publishedTime: post.published_at ?? undefined } };
}

export default async function PostPage({ params, searchParams }: PageProps<"/vitrina/blog/[slug]">) {
  const { slug } = await params;
  const lang = blogLocale((await searchParams).lang);
  const [{ post, payload }, overview, base, origin] = await Promise.all([getRlArticle(slug, lang), getRlOverview(), rlBase(), rlOrigin()]);
  const locale = post.locale ?? "es";
  const url = localizedBlogUrl(`${origin}/blog/${post.slug}`, locale);
  if (payload) {
    const listings = await getListingsBySlug(tourSlugs(payload.content?.root));
    return (
      <>
        <PayloadArticle post={payload} base={base} url={url} brand={overview.brand.name} listings={listings} />
        <div className="rl-wrap pt-10"><Link href={rlPath(base, "/blog")} className="rl-ghost -ml-3"><ArrowLeft size={15} />Todas las guías</Link></div>
      </>
    );
  }
  const tours = post.tours ?? [];
  const imageSrc = (id: string) => rlPath(base, `/blog/imagen/${id}`);

  return (
    <>
      <StructuredData
        data={{
          "@context": "https://schema.org",
          "@type": "BlogPosting",
          headline: post.title,
          description: post.excerpt,
          url,
          mainEntityOfPage: url,
          datePublished: post.published_at,
          dateModified: post.updated_at,
          keywords: post.focus_keyword,
          wordCount: post.word_count,
          author: { "@type": post.author ? "Person" : "Organization", name: post.author ?? overview.brand.name },
          publisher: { "@type": "Organization", name: overview.brand.name },
        }}
      />
      <div className="rl-wrap mt-6">
        <Cover city={post.city} className="overflow-hidden rounded-[2rem]">
          <div className="mx-auto max-w-[860px] px-6 py-14 sm:py-20">
            <Crumbs items={[{ label: "Inicio", href: rlPath(base) }, { label: "Blog", href: rlPath(base, "/blog") }, { label: post.city ? cityName(post.city) : "Guía" }]} />
            <h1 className="rl-h1 mt-4 text-[clamp(30px,4.5vw,48px)]">{post.title}</h1>
            <p className="mt-4 text-[17px] opacity-90" lang={BLOG_LOCALES[locale].hreflang}>{post.excerpt}</p>
            <BlogLanguages path={rlPath(base, `/blog/${post.slug}`)} locales={post.locales} current={locale} className="mt-4 opacity-90" linkClassName="font-semibold underline-offset-4 hover:underline" />
            <p className="mt-5 text-[13px] opacity-80">{post.author ?? "Equipo Rutas Libres"}{post.published_at ? ` · ${formatDate(post.published_at, "long")}` : ""} · {readMinutes(post.word_count)} min de lectura</p>
          </div>
        </Cover>
      </div>
      <article className="rl-wrap pt-10" lang={BLOG_LOCALES[locale].hreflang}>
        <div className="rl-prose mx-auto max-w-[760px] text-[17px] leading-[1.75]">
          {post.cover_image_id && <ArticleFigure src={imageSrc(post.cover_image_id)} alt={post.cover_alt ?? post.title} ratio="cover" priority className="mb-8 rounded-[1.5rem]" />}
          {post.body ? <RichText body={post.body} imageSrc={imageSrc} /> : <p className="rl-muted">El artículo completo se publica desde el editor del blog. Mientras tanto, estos son los tours que recomienda.</p>}
        </div>
      </article>
      {tours.length > 0 && (
        <section className="rl-wrap pt-14">
          <h2 className="rl-h2 mb-6 text-[26px]">Tours recomendados en este artículo</h2>
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{tours.map((tour, index) => <TourCard key={tour.code} listing={tour} base={base} index={index} />)}</div>
        </section>
      )}
      <div className="rl-wrap pt-10"><Link href={rlPath(base, "/blog")} className="rl-ghost -ml-3"><ArrowLeft size={15} />Todas las guías</Link></div>
    </>
  );
}
