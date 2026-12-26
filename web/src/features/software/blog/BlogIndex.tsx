import { CloudOff, SearchX } from "lucide-react";
import { currentProduct } from "@/lib/server/brand";
import type { Metadata } from "next";
import { Button } from "@/components/ui/Button";
import { EmptyState } from "@/components/ui/EmptyState";
import { StructuredData } from "@/features/site/StructuredData";
import { BLOG_BASE, type BlogList } from "@/lib/landing-content";
import { landingAlternates } from "@/lib/landing-seo";
import { getBlogList, softwareOrigin } from "@/lib/server/landing-content";
import { TRIAL_HREF } from "@/lib/software";
import { getLandingSite } from "../content/server";
import type { LandingSite } from "../content/site-content";
import { TitleLines } from "../content/TitleLines";
import type { LandingPhoto } from "../home/photos";
import { PageHero } from "../Section";
import { FeaturedPost, PopularList, PostCard } from "./BlogCards";
import { BlogFilters, BlogSearch } from "./BlogFilters";
import { NewsletterForm } from "./NewsletterForm";

export type BlogSearchParams = Promise<{ sitio?: string; q?: string; orden?: string }>;

export async function blogMetadata(searchParams: BlogSearchParams, category?: { slug: string; label: string }): Promise<Metadata> {
  const [params, site] = await Promise.all([searchParams, getLandingSite()]);
  const seo = site.section("blog", "buscadores");
  const clean = category ? `${BLOG_BASE}/categoria/${category.slug}` : BLOG_BASE;
  const filtered = Boolean(params.sitio || params.q || params.orden);
  return {
    title: category ? `${category.label} · Blog` : seo.text("titulo"),
    description: category ? `Artículos de ${category.label.toLowerCase()} para agencias de viaje y operadores turísticos del Perú.` : seo.text("descripcion"),
    alternates: landingAlternates(`${await softwareOrigin()}${clean}`),
    robots: filtered ? { index: false, follow: true } : undefined,
  };
}

function SidebarBlock({ section, site, list }: { section: string; site: LandingSite; list: BlogList }) {
  const content = site.section("blog", section);
  if (section === "boletin") {
    return (
      <div>
        <h2 className="text-[17px] text-title">{content.text("titulo")}</h2>
        <p className="mb-3 mt-1 text-[15px] leading-[1.55] text-fg-2">{content.text("texto")}</p>
        <NewsletterForm source="blog" cta={content.text("boton")} />
      </div>
    );
  }
  if (section === "populares") {
    return list.popular.length > 0 ? (
      <div>
        <h2 className="mb-3 text-[17px] text-title">{content.text("titulo")}</h2>
        <PopularList cards={list.popular} />
      </div>
    ) : null;
  }
  return (
    <div className="rounded-[6px] bg-[#023577] p-5 text-white">
      <p className="text-[17px] font-semibold leading-snug">{content.text("titulo")}</p>
      <p className="mb-4 mt-1.5 text-[15px] text-white/85">{content.text("texto")}</p>
      <Button href={TRIAL_HREF} className="h-11 rounded-[6px]! bg-white! px-5 text-[15px] text-[#023577]!">
        {content.text("boton")}
      </Button>
    </div>
  );
}

function Sidebar({ list, site }: { list: BlogList; site: LandingSite }) {
  return (
    <aside className="grid grid-cols-[minmax(0,1fr)] content-start gap-9">
      {site.bands("blog").map(({ key }) => (
        <SidebarBlock key={key} section={key} site={site} list={list} />
      ))}
    </aside>
  );
}

export async function BlogIndex({ searchParams, category }: { searchParams: BlogSearchParams; category?: string }) {
  const params = await searchParams;
  const list = await getBlogList({ site: params.sitio, category, q: params.q, order: params.orden });
  const [origin, product, site] = await Promise.all([softwareOrigin(), currentProduct(), getLandingSite()]);
  const hero = site.section("blog", "portada");
  const covers = site.section("blog", "respaldo").rows<{ photo: LandingPhoto }>("fotos").map((row) => row.photo);
  const current = list?.categories.find((item) => item.value === category);

  return (
    <>
      <PageHero eyebrow={hero.text("etiqueta")} title={current ? current.label : <TitleLines lines={hero.lines("titulo")} />} description={current ? `Guías de ${current.label.toLowerCase()} escritas por quienes operan agencias en el Perú.` : hero.text("texto")}>
        {list && <BlogSearch list={list} />}
      </PageHero>
      <section className="mx-auto max-w-[1152px] px-5 border-t border-line py-10 sm:px-8 sm:py-12">
        {!list ? (
          <EmptyState icon={<CloudOff size={22} />} title="No pudimos cargar el blog" description="Vuelve a intentarlo en unos segundos." />
        ) : (
          <>
            {list.featured && (
              <div className="mb-10 border-b border-line pb-10">
                <FeaturedPost card={list.featured} covers={covers} />
              </div>
            )}
            <div className="grid gap-12 lg:grid-cols-[minmax(0,1fr)_300px]">
              <div>
                <BlogFilters list={list} />
                {list.items.length === 0 ? (
                  <div className="mt-8">
                    <EmptyState icon={<SearchX size={22} />} title="No hay artículos con esos filtros" description="Prueba con otra categoría o busca con menos palabras." />
                  </div>
                ) : (
                  <div className="mt-7 grid gap-x-6 gap-y-9 sm:grid-cols-2">
                    {list.items.map((card, index) => (
                      <PostCard key={card.id} card={card} covers={covers} position={index} />
                    ))}
                  </div>
                )}
              </div>
              <Sidebar list={list} site={site} />
            </div>
            <StructuredData
              data={{
                "@context": "https://schema.org",
                "@type": "Blog",
                name: `Blog de ${product.name}`,
                url: `${origin}${BLOG_BASE}`,
                blogPost: list.items
                  .filter((card) => card.site === "kipucontrol")
                  .map((card) => ({ "@type": "BlogPosting", headline: card.title, url: `${origin}${card.href}`, datePublished: card.published_at, author: { "@type": "Person", name: card.author } })),
              }}
            />
          </>
        )}
      </section>
    </>
  );
}
