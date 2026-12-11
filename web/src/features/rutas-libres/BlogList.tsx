import Link from "next/link";
import { StructuredData } from "@/features/site/StructuredData";
import { Cover, EmptyNote, PostCard } from "@/features/rutas-libres/Cards";
import { formatDate } from "@/lib/format";
import { blogCities, cityName, destinationPath, readMinutes, rlPath, type RlPost } from "@/lib/rutas-libres";

export function RlBlogList({ posts, base, origin, city }: { posts: RlPost[]; base: string; origin: string; city?: string }) {
  const cities = blogCities(posts);
  const rows = city ? posts.filter((post) => post.city === city) : posts;
  const [lead, ...rest] = rows;
  const pageUrl = `${origin}${city ? destinationPath(city) : "/blog"}`;

  return (
    <>
      <StructuredData data={{ "@context": "https://schema.org", "@type": "Blog", name: city ? `Guías de ${cityName(city)} · Rutas Libres` : "Blog de Rutas Libres", url: pageUrl, blogPost: rows.map((post) => ({ "@type": "BlogPosting", headline: post.title, url: `${origin}/blog/${post.slug}`, datePublished: post.published_at })) }} />
      <section className="rl-wrap pt-14">
        <span className="rl-kicker">Blog de Rutas Libres</span>
        <h1 className="rl-h1 mt-2 max-w-[20ch] text-[clamp(32px,4.5vw,48px)]">{city ? `Guías para recorrer ${cityName(city)} a pie` : "Guías para recorrer el Perú a pie"}</h1>
        <p className="rl-muted mt-3 max-w-[60ch] text-[17px]">Escritas por guías locales. Cada guía enlaza a los tours de su ciudad.</p>
        {cities.length > 1 && (
          <nav aria-label="Destinos" className="mt-6 flex gap-2 overflow-x-auto pb-1">
            <Link href={rlPath(base, "/blog")} aria-current={city ? undefined : "page"} className="rl-chip">Todos los destinos</Link>
            {cities.map((value) => <Link key={value} href={rlPath(base, destinationPath(value))} aria-current={city === value ? "page" : undefined} className="rl-chip">{cityName(value)}</Link>)}
          </nav>
        )}
      </section>
      <section className="rl-wrap pt-8">
        {!lead ? (
          <EmptyNote>Aún no hay artículos publicados.</EmptyNote>
        ) : (
          <>
            <Link href={rlPath(base, `/blog/${lead.slug}`)} className="rl-card rl-hover group grid overflow-hidden md:grid-cols-[1.2fr_1fr]">
              <Cover city={lead.city} image={lead.cover_image_id ? rlPath(base, `/blog/imagen/${lead.cover_image_id}`) : null} className="min-h-[220px]"><div className="flex h-full items-start p-5"><span className="rl-tag rl-tag-coral">Lo más reciente</span></div></Cover>
              <div className="flex flex-col gap-3 p-7 sm:p-9">
                <span className="rl-muted text-[13px]">{lead.city ? `${cityName(lead.city)} · ` : ""}{readMinutes(lead.word_count)} min de lectura</span>
                <h2 className="rl-h2 text-[28px] transition-colors group-hover:text-[var(--rl-cobalt)]">{lead.title}</h2>
                <p className="rl-muted text-[15px]">{lead.excerpt}</p>
                <span className="rl-muted mt-auto text-[13px]">{lead.author ?? "Equipo Rutas Libres"}{lead.published_at ? ` · ${formatDate(lead.published_at)}` : ""}</span>
              </div>
            </Link>
            {rest.length > 0 && <div className="mt-6 grid gap-5 md:grid-cols-2 lg:grid-cols-3">{rest.map((post, index) => <PostCard key={post.slug} post={post} base={base} index={index} />)}</div>}
          </>
        )}
      </section>
    </>
  );
}
