import Image from "next/image";
import type { ReactNode } from "react";
import type { LandingPhoto } from "@/features/software/home/photos";
import { landingFonts } from "@/features/software/site-fonts";
import { SiteBrand } from "@/features/software/SiteHeader";
import "@/features/software/site.css";
import { ProductText } from "./BrandMark";

interface AuthFrameProps {
  headline: ReactNode;
  description: string;
  footnote?: string;
  photos?: [LandingPhoto, LandingPhoto, LandingPhoto];
  points?: { title: string; text: string }[];
  children: ReactNode;
}

function Photo({ photo, className, priority = false }: { photo: LandingPhoto; className: string; priority?: boolean }) {
  return (
    <div className={`relative overflow-hidden rounded-[6px] ${className}`}>
      <Image src={photo.src} alt={photo.alt} fill priority={priority} sizes="(min-width: 1024px) 34vw, 100vw" className="object-cover" />
    </div>
  );
}

export function AuthFrame({ headline, description, footnote, photos, points, children }: AuthFrameProps) {
  return (
    <div className={`landing ${landingFonts} grid min-h-dvh bg-surface lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]`}>
      <main className="flex flex-col px-5 py-7 sm:px-10">
        <div className="w-fit">
          <SiteBrand />
        </div>
        {photos && (
          <div className="relative -mx-5 mt-6 h-[150px] sm:-mx-10 lg:hidden">
            <Image src={photos[0].src} alt={photos[0].alt} fill priority sizes="100vw" className="object-cover object-[50%_36%]" />
          </div>
        )}
        <div className="mx-auto my-auto w-full max-w-[420px] py-9">{children}</div>
        {footnote && (
          <p className="text-[14px] text-fg-3">
            <ProductText text={footnote} />
          </p>
        )}
      </main>
      <aside className="hidden bg-[#023577] text-white lg:flex lg:flex-col lg:justify-end lg:gap-7 lg:p-7">
        {photos && (
          <div className="grid min-h-0 flex-1 grid-cols-[1.35fr_1fr] grid-rows-2 gap-3">
            <Photo photo={photos[0]} className="row-span-2" priority />
            <Photo photo={photos[1]} className="" />
            <Photo photo={photos[2]} className="" />
          </div>
        )}
        <div className="px-1 pb-1">
          <p className="text-[28px] font-semibold leading-[1.25]">{headline}</p>
          <p className="mt-2 max-w-[62ch] text-[16px] leading-[1.6] text-white/85">{description}</p>
          {points && (
            <dl className="mt-6 grid grid-cols-3 gap-5">
              {points.map((point) => (
                <div key={point.title} className="border-t-2 border-[#FE7502] pt-3">
                  <dt className="text-[15px] font-semibold">{point.title}</dt>
                  <dd className="mt-0.5 text-[14px] leading-[1.45] text-white/80">{point.text}</dd>
                </div>
              ))}
            </dl>
          )}
        </div>
      </aside>
    </div>
  );
}
