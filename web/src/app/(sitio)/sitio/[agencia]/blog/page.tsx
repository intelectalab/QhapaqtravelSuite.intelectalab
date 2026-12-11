import { ArrowRight, Clock } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { Breadcrumbs, PageHero } from "@/features/site/Hero";
import { cn } from "@/lib/cn";
import { formatDate } from "@/lib/format";
import { getSitePostCategories, getSitePosts, getSiteText, siteBase, siteLocale } from "@/lib/server/site";
import { siteHref } from "@/lib/site";
import { siteImageHref } from "@/lib/site-design";
import { DATE_LOCALE } from "@/lib/site-i18n";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/blog">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).blog.title };
}

export default async function BlogPage({ params, searchParams }: PageProps<"/sitio/[agencia]/blog">) {
  const { agencia } = await params;
  const query = await searchParams;
  const requested = typeof query.categoria === "string" ? query.categoria.slice(0, 60) : "";
  const [categories, base, locale] = await Promise.all([getSitePostCategories(agencia).catch(() => []), siteBase(agencia), siteLocale()]);
  const active = categories.find((category) => category.slug === requested) ?? null;
  const posts = await getSitePosts(agencia, active?.slug);
  const site = await getSiteText(agencia);
  const t = site.blog;
  const chip = (selected: boolean) => cn("inline-flex h-9 items-center gap-1.5 rounded-full border px-3.5 text-[13px] font-semibold transition", selected ? "border-transparent bg-brand text-brand-fg" : "border-line bg-surface text-fg-2 hover:border-[color-mix(in_srgb,var(--brand)_40%,transparent)] hover:text-fg");

  return (
    <>
      <PageHero eyebrow={t.eyebrow} title={active ? active.name : t.title} description={active?.description ?? t.description}>
        <div className="mt-5">
          <Breadcrumbs items={[{ label: site.common.home, href: siteHref(base) }, ...(active ? [{ label: t.eyebrow, href: siteHref(base, "/blog") }, { label: active.name }] : [{ label: t.eyebrow }])]} />
        </div>
      </PageHero>
      <div className="mx-auto max-w-[1240px] px-5 pt-12 sm:px-8">
        {categories.length > 0 && (
          <nav aria-label={t.categories} className="scroll-thin mb-8 flex gap-2 overflow-x-auto pb-1">
            <Link href={siteHref(base, "/blog")} scroll={false} aria-current={active ? undefined : "page"} data-testid="site-blog-category:todos" className={chip(!active)}>
              {t.all}
            </Link>
            {categories.map((category) => (
              <Link key={category.slug} href={siteHref(base, `/blog?categoria=${encodeURIComponent(category.slug)}`)} scroll={false} aria-current={active?.slug === category.slug ? "page" : undefined} data-testid={`site-blog-category:${category.slug}`} className={chip(active?.slug === category.slug)}>
                {category.name}
                <span className="font-mono text-[11px] opacity-70">{category.count}</span>
              </Link>
            ))}
          </nav>
        )}
        {posts.length === 0 ? (
          <p className="rounded-2xl border border-dashed border-line px-5 py-10 text-center text-[14px] text-fg-2">{active ? t.emptyCategory : t.empty}</p>
        ) : (
          <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            {posts.map((post, index) => (
              <Link key={post.slug} href={siteHref(base, `/blog/${post.slug}`)} style={{ animationDelay: `${index * 80}ms` }} className="lift group flex animate-[rise-in_460ms_cubic-bezier(0.22,1,0.36,1)_backwards] flex-col gap-3 rounded-2xl border border-line bg-surface p-5 hover:border-[color-mix(in_srgb,var(--brand)_40%,transparent)]">
                {post.cover && (
                  <span className="-mx-5 -mt-5 mb-1 block overflow-hidden rounded-t-2xl border-b border-line">
                    <span role="img" aria-label={post.cover.alt ?? post.title} className="block aspect-[16/9] bg-surface-2 bg-cover bg-center transition-transform duration-700 group-hover:scale-105" style={{ backgroundImage: `url(${siteImageHref(base, post.cover.id)})` }} />
                  </span>
                )}
                <span className="flex flex-wrap items-center gap-2 text-[12px] text-fg-3">
                  {post.category && <span className="rounded-full bg-[color-mix(in_srgb,var(--brand)_10%,transparent)] px-2 py-0.5 font-semibold text-brand-ink">{post.category.name}</span>}
                  {post.published_at && <span>{formatDate(post.published_at, "short", DATE_LOCALE[locale])}</span>}
                  <span className="inline-flex items-center gap-1"><Clock size={12} /> {t.minutes(post.minutes)}</span>
                </span>
                <h2 lang={post.locale} className="text-[18px] font-bold leading-snug tracking-tight text-fg group-hover:text-brand-ink">{post.title}</h2>
                <p lang={post.locale} className="text-[14px] leading-relaxed text-fg-2">{post.excerpt}</p>
                <span className="mt-auto inline-flex items-center gap-1.5 pt-2 text-[13px] font-semibold text-brand-ink transition-[gap] group-hover:gap-2.5">
                  {post.author ? t.by(post.author) : t.eyebrow} <ArrowRight size={14} />
                </span>
              </Link>
            ))}
          </div>
        )}
      </div>
    </>
  );
}
