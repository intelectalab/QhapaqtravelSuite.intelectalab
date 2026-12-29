import Image from "next/image";
import { Button } from "@/components/ui/Button";
import { TRIAL_HREF, contactHref } from "@/lib/software";
import type { SectionContent } from "./content/site-content";
import { TitleLines } from "./content/TitleLines";
import { Knot } from "./home/knots";
import { Reveal } from "./Reveal";

export function Journey({ steps }: { steps: { id: string; stage: string; text: string }[] }) {
  return (
    <ol className="grid gap-x-10 sm:grid-cols-2 lg:grid-cols-3">
      {steps.map((step) => (
        <li key={step.id} className="site-lift site-rule grid grid-cols-[14px_minmax(0,1fr)] gap-x-4 border-t border-line py-6">
          <Knot state="done" className="mt-1.5" />
          <div>
            <h3 className="text-[17px] leading-tight text-title">{step.stage}</h3>
            <p className="mt-1.5 text-[16px] leading-relaxed text-fg-2">{step.text}</p>
          </div>
        </li>
      ))}
    </ol>
  );
}

export function CallToAction({ common, content = common }: { common: SectionContent; content?: SectionContent }) {
  const photo = common.photo("foto");
  return (
    <section className="relative bg-[#023577] text-white">
      <div className="mx-auto grid max-w-[1152px] md:grid-cols-2">
        <Reveal className="px-5 py-12 sm:px-8 sm:py-16 md:pr-12">
          <h2 className="text-[26px] leading-[1.25] sm:text-[30px]"><TitleLines lines={content.lines("titulo")} /></h2>
          <p className="mt-2 text-[16px] leading-[1.6] text-white/85">{content.text("texto")}</p>
          <div className="mt-6 flex flex-wrap gap-3">
            <Button href={TRIAL_HREF} className="h-12 rounded-[6px]! bg-white! px-6 text-[16px] text-[#023577]! hover:bg-white/90!">
              {common.text("boton_prueba")}
            </Button>
            <Button href={contactHref("demo")} className="h-12 rounded-[6px]! border-white/60 bg-transparent px-6 text-[16px] text-white hover:bg-white/10">
              {common.text("boton_demo")}
            </Button>
          </div>
        </Reveal>
        <div className="relative min-h-[220px] md:absolute md:inset-y-0 md:left-1/2 md:right-0">
          <Image src={photo.src} alt={photo.alt} fill sizes="(min-width: 768px) 50vw, 100vw" className="object-cover object-[60%_60%]" />
        </div>
      </div>
    </section>
  );
}
