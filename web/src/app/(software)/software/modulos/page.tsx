import type { Metadata } from "next";
import type { ReactNode } from "react";
import { landingAlternates } from "@/lib/landing-seo";
import { softwareOrigin } from "@/lib/server/landing-content";
import { CallToAction, Journey } from "@/features/software/Blocks";
import { getLandingSite } from "@/features/software/content/server";
import { TitleLines } from "@/features/software/content/TitleLines";
import { getPlansCatalog } from "@/features/software/data";
import { FeatureAvailability } from "@/features/software/FeatureAvailability";
import { areaContents, ModuleAreas } from "@/features/software/ModuleAreas";
import { Band } from "@/features/software/home/Band";
import { ArrowLink, PageHero } from "@/features/software/Section";

export async function generateMetadata(): Promise<Metadata> {
  const seo = (await getLandingSite()).section("funciones", "buscadores");
  return {
    title: seo.text("titulo"),
    description: seo.text("descripcion"),
    alternates: landingAlternates(`${await softwareOrigin()}/software/modulos`),
  };
}

export default async function ModulosPage() {
  const [catalog, site] = await Promise.all([getPlansCatalog(), getLandingSite()]);
  const hero = site.section("funciones", "portada");

  const renderBand = (key: string, tinted: boolean): ReactNode => {
    const content = site.section("funciones", key);
    const title = <TitleLines lines={content.lines("titulo")} />;
    switch (key) {
      case "herramientas":
        return (
          <Band key={key} tinted={tinted} title={title}>
            <ModuleAreas areas={areaContents(site)} />
          </Band>
        );
      case "avance":
        return (
          <Band key={key} tinted={tinted} title={title}>
            <Journey steps={content.rows<{ id: string; stage: string; text: string }>("pasos")} />
          </Band>
        );
      case "planes":
        return (
          catalog && (
            <Band key={key} tinted={tinted} title={title} lead={content.text("texto")} aside={<ArrowLink href="/software/planes#comparar">{content.text("enlace")}</ArrowLink>}>
              <FeatureAvailability catalog={catalog} />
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
      {site.bands("funciones").map((band) => renderBand(band.key, band.tinted))}
      {site.shows("funciones", "cierre") && <CallToAction common={site.section("general", "cierre")} />}
    </>
  );
}
