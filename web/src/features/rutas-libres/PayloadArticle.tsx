import { BadgeCheck } from "lucide-react";
import Image from "next/image";
import { StructuredData } from "@/features/site/StructuredData";
import { formatDate } from "@/lib/format";
import { mediaOf, mediaUrl, type PayloadPost, tableOfContents } from "@/lib/payload-blog";
import { cityName, rlPath } from "@/lib/rutas-libres";
import type { ShowcaseListing } from "@/lib/vitrina";
import { Cover } from "./Cards";
import { FaqList, PostContent } from "./PostContent";
import { Crumbs } from "./Shell";

function relation<T extends object>(value: T | number | null | undefined): T | null {
  return value !== null && typeof value === "object" ? value : null;
}

export function payloadStructuredData(post: PayloadPost, url: string, brand: string) {
  const author = relation(post.author);
  const hero = mediaUrl(mediaOf(post.heroImage), "og");
  const graph: Record<string, unknown>[] = [
    {
      "@type": "BlogPosting",
      headline: post.title,
      description: post.meta?.description ?? post.excerpt,
      url,
      mainEntityOfPage: url,
      datePublished: post.publishedAt,
      dateModified: post.updatedAt,
      keywords: post.focusKeyword,
      wordCount: post.wordCount,
      ...(hero ? { image: hero } : {}),
      author: author ? { "@type": "Person", name: author.name, ...(author.sameAs?.length ? { sameAs: author.sameAs } : {}) } : { "@type": "Organization", name: brand },
      publisher: { "@type": "Organization", name: brand },
    },
  ];
  if (post.faq?.length) graph.push({ "@type": "FAQPage", mainEntity: post.faq.map((item) => ({ "@type": "Question", name: item.question, acceptedAnswer: { "@type": "Answer", text: item.answer } })) });
  return { "@context": "https://schema.org", "@graph": graph };
}

function Title({ post }: { post: PayloadPost }) {
  const accent = post.titleAccent && post.title.endsWith(post.titleAccent) ? post.titleAccent : null;
  if (!accent) return <>{post.title}</>;
  return <>{post.title.slice(0, -accent.length)}<span className="text-[var(--rl-cobalt)]">{accent}</span></>;
}

export function PayloadArticle({ post, base, url, brand, listings }: { post: PayloadPost; base: string; url: string; brand: string; listings: Record<string, ShowcaseListing> }) {
  const author = relation(post.author);
  const city = relation(post.city);
  const hero = mediaOf(post.heroImage);
  const heroSrc = mediaUrl(hero, "cover");
  const toc = tableOfContents(post.content?.root);

  return (
    <>
      <StructuredData data={payloadStructuredData(post, url, brand)} />
      <div className="rl-wrap mt-6">
        <Cover city={city?.slug ?? null} className="overflow-hidden rounded-[2rem]">
          {heroSrc && <Image src={heroSrc} alt={hero?.alt ?? ""} fill priority unoptimized className="object-cover opacity-35" />}
          <div className="relative mx-auto max-w-[860px] px-6 py-14 sm:py-20">
            <Crumbs items={[{ label: "Inicio", href: rlPath(base) }, { label: "Blog", href: rlPath(base, "/blog") }, { label: city ? cityName(city.slug) : "Guía" }]} />
            {post.kicker && <p className="mt-4 text-[13px] font-semibold uppercase tracking-[0.12em] opacity-85">{post.kicker}</p>}
            <h1 className="rl-h1 mt-3 text-[clamp(30px,4.5vw,48px)]"><Title post={post} /></h1>
            <p className="mt-4 text-[17px] opacity-90">{post.excerpt}</p>
            <p className="mt-5 text-[13px] opacity-80">{author?.name ?? "Equipo Rutas Libres"}{post.publishedAt ? ` · ${formatDate(post.publishedAt, "long")}` : ""}{post.readingMinutes ? ` · ${post.readingMinutes} min de lectura` : ""}</p>
          </div>
        </Cover>
        {post.heroCaption && <p className="rl-muted mx-auto mt-2 max-w-[860px] px-6 text-[12.5px]">{post.heroCaption}</p>}
      </div>
      <div className="rl-wrap grid gap-10 pt-10 lg:grid-cols-[minmax(0,760px)_220px] lg:justify-center">
        <article className="text-[17px] leading-[1.75]">
          <PostContent root={post.content?.root} base={base} listings={listings} />
          {post.faq && post.faq.length > 0 && (
            <section className="mt-12">
              <h2 className="rl-h2 mb-5 text-[26px]">Preguntas frecuentes</h2>
              <FaqList items={post.faq} />
            </section>
          )}
          {author && (
            <aside className="rl-card mt-12 flex flex-col gap-1 p-6">
              <p className="inline-flex items-center gap-1.5 font-semibold">{author.name}{author.verified && <BadgeCheck size={16} className="text-[var(--rl-emerald)]" />}</p>
              {author.role && <p className="rl-muted text-[14px]">{author.role}</p>}
              {author.bio && <p className="mt-2 text-[15px]">{author.bio}</p>}
            </aside>
          )}
        </article>
        {toc.length >= 2 && (
          <nav aria-label="Contenido del artículo" className="hidden lg:block">
            <div className="sticky top-28 flex flex-col gap-2 text-[14px]">
              <p className="rl-kicker">En este artículo</p>
              {toc.map((item) => <a key={item.id} href={`#${item.id}`} className="rl-muted hover:text-[var(--rl-cobalt)]">{item.text}</a>)}
            </div>
          </nav>
        )}
      </div>
    </>
  );
}
