import Image from "next/image";
import type { SectionContent } from "../content/site-content";
import type { LandingPhoto } from "./photos";

interface Trip {
  photo: LandingPhoto;
  name: string;
  kind: string;
}

export function Destinations({ content }: { content: SectionContent }) {
  return (
    <ul className="grid grid-cols-2 gap-x-4 gap-y-6 sm:grid-cols-3 lg:grid-cols-6">
      {content.rows<Trip>("lista").map((trip, index) => (
        <li key={index} className="site-card">
          <div className="site-photo relative aspect-[4/3] overflow-hidden rounded-[6px]">
            <Image src={trip.photo.src} alt={trip.photo.alt} fill sizes="(min-width: 1024px) 170px, (min-width: 640px) 33vw, 50vw" className="object-cover" />
          </div>
          <h3 className="mt-2.5 text-[16px] leading-tight text-title">{trip.name}</h3>
          <p className="mt-0.5 text-[14px] text-fg-3">{trip.kind}</p>
        </li>
      ))}
    </ul>
  );
}
