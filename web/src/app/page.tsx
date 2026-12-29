import { CloudOff } from "lucide-react";
import type { Metadata } from "next";
import type { ReactNode } from "react";
import { EmptyState } from "@/components/ui/EmptyState";
import { CallToAction } from "@/features/software/Blocks";
import { getLandingSite } from "@/features/software/content/server";
import { TitleLines } from "@/features/software/content/TitleLines";
import { getPlansCatalog, hasAgencySession } from "@/features/software/data";
import { Faq } from "@/features/software/Faq";
import { Band } from "@/features/software/home/Band";
import { BusinessTypes } from "@/features/software/home/BusinessTypes";
import { Destinations } from "@/features/software/home/Destinations";
import { Hero } from "@/features/software/home/Hero";
import { MessageToBooking } from "@/features/software/home/MessageToBooking";
import { PlanTable } from "@/features/software/home/PlanTable";
import { RoleViews, type RoleText } from "@/features/software/home/RoleViews";
import { ToolIndex } from "@/features/software/home/ToolIndex";
import { TripLine } from "@/features/software/home/TripLine";
import { Reveal } from "@/features/software/Reveal";
import { areaContents } from "@/features/software/ModuleAreas";
import { ArrowLink } from "@/features/software/Section";
import { SiteFrame } from "@/features/software/SiteFrame";
import { softwareNodes } from "@/features/software/seo";
import { StructuredData } from "@/features/site/StructuredData";
import { cn } from "@/lib/cn";
import { landingAlternates } from "@/lib/landing-seo";
import { currentProduct } from "@/lib/server/brand";
import { softwareOrigin } from "@/lib/server/landing-content";

export async function generateMetadata(): Promise<Metadata> {
  const seo = (await getLandingSite()).section("inicio", "buscadores");
  return {
    title: { absolute: seo.text("titulo") },
    description: seo.text("descripcion"),
    alternates: landingAlternates(`${await softwareOrigin()}/`),
  };
}

export default async function Home() {
  const [catalog, signedIn, origin, product, site] = await Promise.all([getPlansCatalog(), hasAgencySession(), softwareOrigin(), currentProduct(), getLandingSite()]);
  const faq = catalog && site.shows("inicio", "preguntas") ? site.faq : [];

  const renderBand = (key: string, tinted: boolean): ReactNode => {
    const content = site.section("inicio", key);
    const title = <TitleLines lines={content.lines("titulo")} />;
    switch (key) {
      case "mensaje":
        return (
          <Band key={key} tinted={tinted} title={title}>
            <MessageToBooking content={content} />
          </Band>
        );
      case "viaje":
        return (
          <Band key={key} tinted={tinted} title={title} lead={content.text("texto")}>
            <TripLine content={content} catalog={catalog} />
          </Band>
        );
      case "roles":
        return (
          <Band key={key} tinted={tinted} title={title}>
            <RoleViews roles={content.rows<RoleText>("vistas")} closing={content.text("cierre")} />
          </Band>
        );
      case "destinos":
        return (
          <Band key={key} tinted={tinted} title={title}>
            <Destinations content={content} />
          </Band>
        );
      case "tipos":
        return (
          <Band key={key} tinted={tinted} title={title} aside={<ArrowLink href="/software/agencias">{content.text("enlace")}</ArrowLink>}>
            <BusinessTypes content={content} catalog={catalog} />
          </Band>
        );
      case "planes":
        return (
          <Band key={key} id="planes" tinted={tinted} title={title} lead={content.text("texto")} aside={catalog && <ArrowLink href="/software/planes#comparar">{content.text("enlace")}</ArrowLink>}>
            {catalog ? <PlanTable catalog={catalog} /> : <EmptyState icon={<CloudOff size={22} />} title="No pudimos cargar los planes" description="Vuelve a intentarlo en unos segundos." />}
          </Band>
        );
      case "herramientas":
        return (
          <Band key={key} tinted={tinted} title={title} aside={<ArrowLink href="/software/modulos">{content.text("enlace")}</ArrowLink>}>
            <ToolIndex areas={areaContents(site)} />
          </Band>
        );
      case "preguntas":
        return (
          faq.length > 0 && (
            <section key={key} className={cn("border-t border-line", tinted ? "bg-bg" : "bg-surface")}>
              <div className="mx-auto max-w-[840px] px-5 py-12 sm:px-8 sm:py-14">
                <Reveal as="h2" className="mb-6 text-[25px] leading-[1.25] text-title sm:text-[28px]">
                  {title}
                </Reveal>
                <Reveal>
                  <Faq items={faq} />
                </Reveal>
              </div>
            </section>
          )
        );
      default:
        return null;
    }
  };

  return (
    <SiteFrame>
      <Hero signedIn={signedIn} content={site.section("inicio", "portada")} panelLabel={site.section("general", "menu").text("panel")} departures={site.shows("inicio", "salidas") ? site.section("inicio", "salidas") : null} />
      {site.bands("inicio").map((band) => renderBand(band.key, band.tinted))}
      {site.shows("inicio", "cierre") && <CallToAction common={site.section("general", "cierre")} />}
      <StructuredData data={softwareNodes(origin, catalog, faq, product, site.section("general", "buscadores").text("descripcion"))} />
    </SiteFrame>
  );
}
