import { CloudOff } from "lucide-react";
import type { Metadata } from "next";
import Image from "next/image";
import { landingAlternates } from "@/lib/landing-seo";
import { softwareOrigin } from "@/lib/server/landing-content";
import { EmptyState } from "@/components/ui/EmptyState";
import { getLandingSite } from "@/features/software/content/server";
import { TitleLines } from "@/features/software/content/TitleLines";
import { getDemoOptions } from "@/features/software/data";
import { DemoForm } from "@/features/software/DemoForm";
import { Knot } from "@/features/software/home/knots";
import { Eyebrow } from "@/features/software/Section";
import { requestDemo } from "./actions";

export async function generateMetadata(): Promise<Metadata> {
  const seo = (await getLandingSite()).section("contacto", "buscadores");
  return {
    title: seo.text("titulo"),
    description: seo.text("descripcion"),
    alternates: landingAlternates(`${await softwareOrigin()}/software/contacto`),
  };
}

export default async function ContactoPage({ searchParams }: PageProps<"/software/contacto">) {
  const [{ tipo, plan, ciclo }, options, site] = await Promise.all([searchParams, getDemoOptions(), getLandingSite()]);
  const planCode = typeof plan === "string" && options?.plans.some((item) => item.code === plan) ? plan : undefined;

  const hero = site.section("contacto", "portada");
  const photo = hero.photo("foto");
  const steps = site.shows("contacto", "pasos") ? site.section("contacto", "pasos").rows<{ title: string; text: string }>("lista") : [];

  return (
    <section>
      <div className="mx-auto grid max-w-[1152px] gap-x-14 gap-y-9 px-5 py-9 sm:px-8 sm:py-11 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
        <div>
          <Eyebrow>{hero.text("etiqueta")}</Eyebrow>
          <h1 className="mt-3 text-[31px] leading-[1.17] text-title sm:text-[38px]">
            <TitleLines lines={hero.lines("titulo")} />
          </h1>
          <p className="mt-4 text-[17px] leading-[1.6] text-fg-2">{hero.text("texto")}</p>
          <div className="relative mt-7 aspect-[3/2] overflow-hidden rounded-[6px] max-lg:hidden">
            <Image src={photo.src} alt={photo.alt} fill priority sizes="430px" className="object-cover" />
          </div>
          {steps.length > 0 && (
            <ol className="mt-7">
              {steps.map((step, index) => (
                <li key={index} className="relative grid grid-cols-[14px_minmax(0,1fr)] gap-x-4 pb-5 last:pb-0">
                  {index < steps.length - 1 && <span aria-hidden className="absolute bottom-0 left-[6px] top-2 w-0.5 translate-y-1.5 bg-line" />}
                  <Knot state={index === 0 ? "current" : "pending"} className="mt-1" />
                  <div>
                    <h2 className="text-[16px] leading-snug text-title">{step.title}</h2>
                    <p className="mt-0.5 text-[15px] leading-[1.55] text-fg-2">{step.text}</p>
                  </div>
                </li>
              ))}
            </ol>
          )}
        </div>
        <div className="self-start rounded-[6px] border border-line bg-surface p-5 sm:p-7">
          {options ? (
            <DemoForm options={options} action={requestDemo} initialKind={tipo === "prueba" ? "trial" : "demo"} initialPlan={planCode} initialCycle={ciclo === "anual" ? "year" : "month"} />
          ) : (
            <EmptyState icon={<CloudOff size={22} />} title="El formulario no está disponible" description="Vuelve a intentarlo en unos segundos." />
          )}
        </div>
      </div>
    </section>
  );
}
