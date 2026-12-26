import { CloudOff } from "lucide-react";
import { currentProduct } from "@/lib/server/brand";
import type { Metadata } from "next";
import Image from "next/image";
import type { ReactNode } from "react";
import { landingAlternates } from "@/lib/landing-seo";
import { EmptyState } from "@/components/ui/EmptyState";
import { CallToAction } from "@/features/software/Blocks";
import { getLandingSite } from "@/features/software/content/server";
import { TitleLines } from "@/features/software/content/TitleLines";
import { getDemoOptions, getPlansCatalog } from "@/features/software/data";
import { SalesLeadForm } from "@/features/software/SalesLeadForm";
import { SubscriptionPerks } from "@/features/software/SubscriptionPerks";
import { Faq } from "@/features/software/Faq";
import { Band } from "@/features/software/home/Band";
import { PlanTable } from "@/features/software/home/PlanTable";
import { PlanComparison } from "@/features/software/PlanComparison";
import { ArrowLink, PageHero } from "@/features/software/Section";
import { softwareNodes } from "@/features/software/seo";
import { StructuredData } from "@/features/site/StructuredData";
import { softwareOrigin } from "@/lib/server/landing-content";

export async function generateMetadata(): Promise<Metadata> {
  const seo = (await getLandingSite()).section("planes", "buscadores");
  return {
    title: seo.text("titulo"),
    description: seo.text("descripcion"),
    alternates: landingAlternates(`${await softwareOrigin()}/software/planes`),
  };
}

export default async function PlanesPage({ searchParams }: PageProps<"/software/planes">) {
  const [{ ciclo }, catalog, options, origin, product, site] = await Promise.all([searchParams, getPlansCatalog(), getDemoOptions(), softwareOrigin(), currentProduct(), getLandingSite()]);
  const faq = catalog && site.shows("planes", "preguntas") ? site.faq.filter((item) => item.plans) : [];
  const hero = site.section("planes", "portada");

  const renderBand = (key: string, tinted: boolean): ReactNode => {
    const content = site.section("planes", key);
    const title = <TitleLines lines={content.lines("titulo")} />;
    switch (key) {
      case "precios":
        return (
          <Band key={key} tinted={tinted} title={title} aside={site.shows("planes", "comparar") && <ArrowLink href="#comparar">{content.text("enlace")}</ArrowLink>}>
            {catalog ? (
              <PlanTable catalog={catalog} initialCycle={ciclo === "anual" ? "year" : "month"} direct />
            ) : (
              <EmptyState icon={<CloudOff size={22} />} title="No pudimos cargar los planes" description="Vuelve a intentarlo en unos segundos." />
            )}
          </Band>
        );
      case "comparar":
        return (
          catalog && (
            <Band key={key} id="comparar" tinted={tinted} title={title} lead={content.text("texto")}>
              <PlanComparison catalog={catalog} />
            </Band>
          )
        );
      case "pago":
        return (
          <Band key={key} tinted={tinted} title={title}>
            <SubscriptionPerks perks={content.rows<{ title: string; text: string }>("lista")} />
          </Band>
        );
      case "ventas":
        return (
          options && (
            <Band key={key} id="ventas" tinted={tinted} title={title} lead={content.text("texto")}>
              <div className="grid gap-x-12 gap-y-8 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)]">
                <div className="relative aspect-[3/2] overflow-hidden rounded-[6px] lg:aspect-auto">
                  <Image src={content.photo("foto").src} alt={content.photo("foto").alt} fill sizes="(min-width: 1024px) 350px, 100vw" className="object-cover object-[65%_50%]" />
                </div>
                <div className="rounded-[6px] border border-line bg-surface p-5 sm:p-7">
                  <SalesLeadForm options={options} plan={catalog?.plans.find((plan) => plan.rank >= 3)?.code} />
                </div>
              </div>
            </Band>
          )
        );
      case "preguntas":
        return (
          faq.length > 0 && (
            <Band key={key} tinted={tinted} title={title}>
              <div className="max-w-[840px]">
                <Faq items={faq} />
              </div>
            </Band>
          )
        );
      default:
        return null;
    }
  };

  return (
    <>
      <PageHero eyebrow={hero.text("etiqueta")} title={<TitleLines lines={hero.lines("titulo")} />} photo={hero.photo("foto")} description={hero.text("texto")} />
      {site.bands("planes").map((band) => renderBand(band.key, band.tinted))}
      {site.shows("planes", "cierre") && <CallToAction common={site.section("general", "cierre")} content={site.section("planes", "cierre")} />}
      <StructuredData data={softwareNodes(origin, catalog, faq, product, site.section("general", "buscadores").text("descripcion"))} />
    </>
  );
}
