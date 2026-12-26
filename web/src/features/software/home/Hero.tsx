import Image from "next/image";
import { Button } from "@/components/ui/Button";
import { TRIAL_HREF, contactHref } from "@/lib/software";
import type { SectionContent } from "../content/site-content";
import { TitleLines } from "../content/TitleLines";
import { DemoTourButton } from "../DemoTour";
import { DepartureBoard } from "./DepartureBoard";

export function Hero({ signedIn, content, panelLabel, departures }: { signedIn: boolean; content: SectionContent; panelLabel: string; departures: SectionContent | null }) {
  const photo = content.photo("foto");
  return (
    <section className="bg-surface">
      <div className="mx-auto max-w-[1152px] px-5 pb-12 pt-8 sm:px-8 sm:pt-10">
        <div className="grid gap-x-14 gap-y-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.06fr)] lg:items-center">
          <div>
            <p className="text-[15px] font-semibold text-accent">{content.text("etiqueta")}</p>
            <h1 className="mt-3 text-[34px] leading-[1.14] text-title sm:text-[42px]">
              <TitleLines lines={content.lines("titulo")} />
            </h1>
            <p className="mt-4 max-w-[46ch] text-[17px] leading-[1.6] text-fg-2">{content.text("texto")}</p>
            <div className="mt-6 flex flex-wrap items-center gap-3">
              <Button href={signedIn ? "/dashboard" : TRIAL_HREF} variant="primary" className="h-12 rounded-[6px]! px-6 text-[16px]">
                {signedIn ? panelLabel : content.text("boton")}
              </Button>
              <Button href={contactHref("demo")} variant="secondary" className="border-fg-3/50! h-12 rounded-[6px]! px-6 text-[16px]">
                {content.text("boton_demo")}
              </Button>
            </div>
            <p className="mt-4 text-[15px] text-fg-3">{content.text("nota")}</p>
          </div>
          <div className="relative aspect-[3/2] overflow-hidden rounded-[6px]">
            <Image src={photo.src} alt={photo.alt} fill priority sizes="(min-width: 1024px) 560px, 100vw" className="object-cover" />
          </div>
        </div>
        <div className="mt-10">
          {departures && <DepartureBoard content={departures} />}
          <DemoTourButton label={content.text("recorrido")} className="mt-2 px-0! text-[15px]! text-accent! hover:bg-transparent! hover:underline" />
        </div>
      </div>
    </section>
  );
}
