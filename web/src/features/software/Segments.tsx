import Image from "next/image";
import Link from "next/link";
import { screensOf, NAV_GROUPS } from "@/config/navigation";
import { contactHref, type SoftwareOverview } from "@/lib/software";
import type { SectionContent } from "./content/site-content";
import type { LandingPhoto } from "./home/photos";
import { Reveal } from "./Reveal";

interface SegmentText {
  id: string;
  pitch: string;
  photo: LandingPhoto;
}

const SEGMENT_SCREENS: Record<string, string[]> = {
  "Agencia de viajes minorista": ["/crm/leads", "/cotizaciones", "/finanzas/cobros", "/canales/portal-cliente"],
  "Operador turístico": ["/catalogo/salidas", "/catalogo/cupos", "/operaciones/asignaciones", "/operaciones/vouchers"],
  "DMC / receptivo": ["/canales/b2b", "/catalogo/tarifas", "/operaciones/ordenes", "/admin/monedas"],
  "Agencia corporativa": ["/aprobaciones", "/operaciones/documentos-viaje", "/finanzas/facturacion", "/reportes"],
  "Agencia mayorista": ["/canales/b2b", "/finanzas/comisiones", "/catalogo/productos", "/finanzas/conciliacion"],
};

const SCREENS = new Map(screensOf(NAV_GROUPS).map((screen) => [screen.href, screen]));

export function Segments({ segments, content }: { segments: SoftwareOverview["segments"]; content: SectionContent }) {
  const texts = content.rows<SegmentText>("lista");
  return (
    <ul>
      {segments.map((segment) => {
        const info = texts.find((item) => item.id === segment.type);
        if (!info) return null;
        return (
          <Reveal as="li" key={segment.type} className="site-card grid gap-x-10 gap-y-4 border-t border-line py-7 first:border-t-0 first:pt-0 last:pb-0 sm:grid-cols-[240px_minmax(0,1fr)] sm:items-center">
            <div className="site-photo relative aspect-[3/2] overflow-hidden rounded-[6px]">
              <Image src={info.photo.src} alt={info.photo.alt} fill sizes="(min-width: 640px) 240px, 100vw" className="object-cover" />
            </div>
            <div>
              <h3 className="text-[19px] leading-snug text-title">{segment.type}</h3>
              <p className="mt-1.5 max-w-[68ch] text-[16px] leading-[1.6] text-fg-2">{info.pitch}</p>
              <p className="mt-2 text-[15px] text-fg">
                <span className="text-fg-3">{content.text("inicio")} </span>
                {(SEGMENT_SCREENS[segment.type] ?? []).map((href) => SCREENS.get(href)?.label).filter(Boolean).join(", ")}.
              </p>
              <Link href={contactHref("demo", segment.plan ?? undefined)} className="mt-2 inline-block py-1 text-[15px] font-semibold text-accent underline decoration-1 underline-offset-4 hover:decoration-2">
                {content.text("enlace")}
              </Link>
            </div>
          </Reveal>
        );
      })}
    </ul>
  );
}
