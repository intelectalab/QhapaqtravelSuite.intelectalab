import type { SectionContent } from "../content/site-content";
import { Knot } from "./knots";

export function MessageToBooking({ content }: { content: SectionContent }) {
  return (
    <div className="grid items-center md:grid-cols-[minmax(0,5fr)_72px_minmax(0,7fr)]">
      <div className="site-lift rounded-[6px] border border-line bg-surface px-6 py-5">
        <p className="text-[14px] text-fg-3">{content.text("canal")}</p>
        <p className="mt-1.5 text-[17px] leading-[1.5] text-fg">{content.text("mensaje")}</p>
      </div>
      <div aria-hidden className="relative grid h-12 place-items-center md:h-full">
        <span className="absolute h-full w-px bg-line md:h-px md:w-full" />
        <Knot state="current" />
      </div>
      <div className="site-lift rounded-[6px] border border-line bg-surface px-6 py-5">
        <p className="flex flex-wrap justify-between gap-x-4 text-[16px] font-semibold text-fg">
          {content.text("reserva")} <span className="text-ok">{content.text("estado")}</span>
        </p>
        <dl className="mt-3 grid grid-cols-2 gap-x-6 gap-y-3 lg:grid-cols-4">
          {content.rows<{ label: string; value: string }>("datos").map(({ label, value }, index) => (
            <div key={index}>
              <dt className="text-[14px] text-fg-3">{label}</dt>
              <dd className="text-[15px] leading-snug text-fg">{value}</dd>
            </div>
          ))}
        </dl>
      </div>
    </div>
  );
}
