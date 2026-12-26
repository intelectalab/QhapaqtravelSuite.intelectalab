import { CloudOff } from "lucide-react";
import type { Metadata } from "next";
import { landingAlternates } from "@/lib/landing-seo";
import { softwareOrigin } from "@/lib/server/landing-content";
import { EmptyState } from "@/components/ui/EmptyState";
import { CallToAction } from "@/features/software/Blocks";
import { getLandingSite } from "@/features/software/content/server";
import { TitleLines } from "@/features/software/content/TitleLines";
import { getOverview } from "@/features/software/data";
import { Band } from "@/features/software/home/Band";
import { PageHero } from "@/features/software/Section";
import { Segments } from "@/features/software/Segments";

export async function generateMetadata(): Promise<Metadata> {
  const seo = (await getLandingSite()).section("agencias", "buscadores");
  return {
    title: seo.text("titulo"),
    description: seo.text("descripcion"),
    alternates: landingAlternates(`${await softwareOrigin()}/software/agencias`),
  };
}

export default async function AgenciasPage() {
  const [overview, site] = await Promise.all([getOverview(), getLandingSite()]);
  const hero = site.section("agencias", "portada");
  const types = site.section("agencias", "tipos");

  return (
    <>
      <PageHero eyebrow={hero.text("etiqueta")} title={<TitleLines lines={hero.lines("titulo")} />} photo={hero.photo("foto")} description={hero.text("texto")} />
      <Band title={<TitleLines lines={types.lines("titulo")} />}>
        {overview ? <Segments segments={overview.segments} content={types} /> : <EmptyState icon={<CloudOff size={22} />} title="No pudimos cargar esta sección" description="Vuelve a intentarlo en unos segundos." />}
      </Band>
      {site.shows("agencias", "cierre") && <CallToAction common={site.section("general", "cierre")} />}
    </>
  );
}
