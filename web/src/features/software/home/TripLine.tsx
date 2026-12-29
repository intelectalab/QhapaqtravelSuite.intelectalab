import Image from "next/image";
import type { CSSProperties } from "react";
import { cn } from "@/lib/cn";
import type { PlansCatalog } from "@/lib/software";
import type { SectionContent } from "../content/site-content";
import { Reveal } from "../Reveal";
import { Knot, type KnotState } from "./knots";

interface Stage {
  id: string;
  name: string;
  text: string;
  record: string;
  value: string;
}

const STAGES: Record<string, { feature: string; state: KnotState }> = {
  consulta: { feature: "module.crm", state: "done" },
  cotizacion: { feature: "module.quotes", state: "done" },
  reserva: { feature: "module.reservations", state: "current" },
  viaje: { feature: "module.operations", state: "pending" },
  cobro: { feature: "module.profitability", state: "pending" },
};

function availability(catalog: PlansCatalog | null, feature: string): string | null {
  const row = catalog?.features.flatMap((group) => group.items).find((item) => item.key === feature);
  const first = row ? catalog?.plans.find((plan) => row.values[plan.code]) : undefined;
  return first && first.rank > 1 ? `Desde el plan ${first.name}` : null;
}

export function TripLine({ content, catalog }: { content: SectionContent; catalog: PlansCatalog | null }) {
  const photo = content.photo("foto");
  const stages = content.rows<Stage>("pasos");
  return (
    <div className="grid gap-x-14 gap-y-8 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)]">
      <div className="relative aspect-[3/2] overflow-hidden rounded-[6px] lg:aspect-auto">
        <Image src={photo.src} alt={photo.alt} fill sizes="(min-width: 1024px) 360px, 100vw" className="object-cover" />
      </div>
      <Reveal as="ol" quiet amount={0.3}>
        {stages.map((stage, index) => {
          const { feature, state } = STAGES[stage.id];
          const plan = availability(catalog, feature);
          return (
            <li key={stage.id} style={{ "--step": index } as CSSProperties} className="relative grid grid-cols-[14px_minmax(0,1fr)] gap-x-5 pb-7 last:pb-0">
              {index < stages.length - 1 && <span aria-hidden className={cn("site-line absolute bottom-0 left-[6px] top-2 w-0.5 translate-y-2", state === "done" ? "bg-t1" : "bg-line")} />}
              <Knot state={state} className="site-knot mt-1.5" />
              <div className="grid items-center gap-x-8 gap-y-3 sm:grid-cols-[minmax(0,1fr)_310px]">
                <div>
                  <h3 className="text-[17px] leading-snug text-title">{stage.name}</h3>
                  <p className="mt-0.5 text-[16px] leading-[1.5] text-fg-2">{stage.text}</p>
                  {plan && <p className="mt-0.5 text-[14px] text-fg-3">{plan}</p>}
                </div>
                <p className="site-lift site-record flex justify-between gap-4 rounded-[6px] border border-line bg-bg px-4 py-2.5 text-[14px] text-fg-2">
                  {stage.record} <b className="whitespace-nowrap font-semibold text-fg">{stage.value}</b>
                </p>
              </div>
            </li>
          );
        })}
      </Reveal>
    </div>
  );
}
