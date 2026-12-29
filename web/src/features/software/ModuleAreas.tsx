import Image from "next/image";
import { MODULE_AREAS, type ModuleArea } from "@/lib/software";
import type { LandingSite } from "./content/site-content";
import type { LandingPhoto } from "./home/photos";
import { Reveal } from "./Reveal";

export interface AreaContent extends ModuleArea {
  title: string;
  pitch: string;
  photo: LandingPhoto | null;
}

export function areaContents(site: LandingSite): AreaContent[] {
  const texts = site.section("funciones", "herramientas").rows<Omit<AreaContent, "groups">>("areas");
  return texts.flatMap((text) => {
    const area = MODULE_AREAS.find((item) => item.id === text.id);
    return area ? [{ ...area, ...text }] : [];
  });
}

export function ModuleAreas({ areas }: { areas: AreaContent[] }) {
  return (
    <div>
      {areas.map((area) => {
        const { photo } = area;
        return (
          <Reveal as="section" key={area.id} className="site-card grid gap-x-14 gap-y-6 border-t border-line py-9 first:border-t-0 first:pt-0 last:pb-0 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)]">
            <div>
              <h2 className="text-[22px] leading-snug text-title">{area.title}</h2>
              <p className="mt-2 max-w-[56ch] text-[16px] leading-[1.6] text-fg-2">{area.pitch}</p>
              {photo && (
                <div className="site-photo relative mt-5 aspect-[3/2] overflow-hidden rounded-[6px]">
                  <Image src={photo.src} alt={photo.alt} fill sizes="(min-width: 1024px) 350px, 100vw" className="object-cover" />
                </div>
              )}
            </div>
            <div className="grid content-start gap-7">
              {area.groups.map((group) => (
                <div key={group.id}>
                  <h3 className="border-b-2 border-t1 pb-2 text-[16px] text-title">{group.label}</h3>
                  <ul className="grid grid-cols-2 gap-x-6 text-[15px] text-fg-2 lg:grid-cols-3">
                    {group.screens.map((screen) => (
                      <li key={screen.href} className="border-b border-line py-2">
                        {screen.label}
                      </li>
                    ))}
                  </ul>
                </div>
              ))}
            </div>
          </Reveal>
        );
      })}
    </div>
  );
}
