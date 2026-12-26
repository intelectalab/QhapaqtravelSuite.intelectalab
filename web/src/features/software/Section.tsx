import Image from "next/image";
import Link from "next/link";
import type { ReactNode } from "react";
import { cn } from "@/lib/cn";
import type { LandingPhoto } from "./home/photos";

export function Eyebrow({ children, className }: { children: ReactNode; className?: string }) {
  return <p className={cn("text-[15px] font-semibold text-accent", className)}>{children}</p>;
}

export function PageHero({ eyebrow, title, description, photo, children }: { eyebrow: string; title: ReactNode; description: ReactNode; photo?: LandingPhoto; children?: ReactNode }) {
  return (
    <section className="bg-surface">
      <div className={cn("mx-auto grid max-w-[1152px] grid-cols-[minmax(0,1fr)] gap-x-14 gap-y-8 px-5 py-9 sm:px-8 sm:py-11", photo && "lg:grid-cols-[minmax(0,1fr)_minmax(0,0.9fr)] lg:items-center")}>
        <div className="max-w-[720px]">
          <Eyebrow>{eyebrow}</Eyebrow>
          <h1 className="mt-3 text-[31px] leading-[1.17] text-title sm:text-[38px]">{title}</h1>
          <p className="mt-4 max-w-[62ch] text-[17px] leading-[1.6] text-fg-2">{description}</p>
          {children && <div className="mt-6">{children}</div>}
        </div>
        {photo && (
          <div className="relative aspect-[16/9] overflow-hidden rounded-[6px]">
            <Image src={photo.src} alt={photo.alt} fill priority sizes="(min-width: 1024px) 500px, 100vw" className="object-cover" />
          </div>
        )}
      </div>
    </section>
  );
}

export function ArrowLink({ href, children }: { href: string; children: ReactNode }) {
  return (
    <Link href={href} className="inline-block py-1 text-[15px] font-semibold text-accent underline decoration-1 underline-offset-4 hover:decoration-2">
      {children}
    </Link>
  );
}
