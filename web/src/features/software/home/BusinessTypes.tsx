import Image from "next/image";
import type { PlansCatalog } from "@/lib/software";
import type { SectionContent } from "../content/site-content";
import type { LandingPhoto } from "./photos";

interface BusinessType {
  name: string;
  start: string;
  rank: number;
  photo: LandingPhoto;
}

export function BusinessTypes({ content, catalog }: { content: SectionContent; catalog: PlansCatalog | null }) {
  return (
    <ul className="grid gap-x-6 gap-y-9 md:grid-cols-3">
      {content.rows<BusinessType>("lista").map((type, index) => {
        const plan = catalog?.plans.find((item) => item.rank === type.rank);
        return (
          <li key={index} className="site-card">
            <div className="site-photo relative aspect-[3/2] overflow-hidden rounded-[6px]">
              <Image src={type.photo.src} alt={type.photo.alt} fill sizes="(min-width: 768px) 350px, 100vw" className="object-cover" />
            </div>
            <h3 className="mt-4 text-[18px] leading-snug text-title">{type.name}</h3>
            <p className="mt-1.5 text-[16px] leading-[1.55] text-fg-2">{type.start}</p>
            {plan && <p className="mt-2 text-[15px] text-fg-3">Empieza con el plan {plan.name}</p>}
          </li>
        );
      })}
    </ul>
  );
}
