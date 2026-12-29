import type { CSSProperties } from "react";
import { cn } from "@/lib/cn";
import type { SectionContent } from "../content/site-content";
import { Reveal } from "../Reveal";

const ROW_DELAY = 180;
const SEAT_DELAY = 32;

interface Departure {
  trip: string;
  leaves: string;
  taken: number;
  seats: number;
  due: string;
  status: string;
  ready: boolean;
}

function SeatMap({ departure, row }: { departure: Departure; row: number }) {
  return (
    <span aria-hidden className="grid w-fit grid-flow-col grid-rows-2 gap-[3px]">
      {Array.from({ length: departure.seats }, (_, seat) => (
        <span
          key={seat}
          style={seat < departure.taken ? ({ "--seat-delay": `${300 + row * ROW_DELAY + seat * SEAT_DELAY}ms` } as CSSProperties) : undefined}
          className={cn("h-[9px] w-[7px] rounded-t-[3px] rounded-b-[1px]", seat < departure.taken ? "site-seat bg-t1" : "bg-t2")}
        />
      ))}
    </span>
  );
}

function Seats({ departure, row }: { departure: Departure; row: number }) {
  return (
    <span className="flex items-center gap-4">
      <span className="w-[4.6em] whitespace-nowrap">
        {departure.taken} de {departure.seats}
      </span>
      <span className="hidden lg:block">
        <SeatMap departure={departure} row={row} />
      </span>
    </span>
  );
}

function Status({ departure }: { departure: Departure }) {
  return <span className={cn("font-semibold", departure.ready ? "text-ok" : "text-bad")}>{departure.status}</span>;
}

export function DepartureBoard({ content }: { content: SectionContent }) {
  const departures = content.rows<Departure>("filas");
  return (
    <Reveal as="figure" quiet amount={0.35} className="overflow-hidden rounded-[6px] border border-line bg-surface">
      <figcaption className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 border-b border-line bg-bg px-5 py-3 sm:px-6">
        <span className="text-[16px] font-semibold text-title">{content.text("titulo")}</span>
        <span className="text-[14px] text-fg-3">{content.text("resumen")}</span>
      </figcaption>

      <table className="hidden w-full text-left text-[15px] text-fg md:table">
        <thead className="text-[14px] text-fg-3">
          <tr>
            {["Salida", "Sale", "Pasajeros", "Por cobrar", "Cómo va"].map((label) => (
              <th key={label} scope="col" className="px-6 py-2.5 font-normal">
                {label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {departures.map((departure, index) => (
            <tr key={index} className="border-t border-line transition-colors hover:bg-bg">
              <th scope="row" className="px-6 py-3 font-semibold">
                {departure.trip}
              </th>
              <td className="px-6 py-3 text-fg-2">{departure.leaves}</td>
              <td className="px-6 py-3">
                <Seats departure={departure} row={index} />
              </td>
              <td className="px-6 py-3">{departure.due}</td>
              <td className="px-6 py-3">
                <Status departure={departure} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>

      <ul className="md:hidden">
        {departures.map((departure, index) => (
          <li key={index} className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-0.5 border-t border-line px-5 py-3 first:border-t-0">
            <b className="font-semibold text-fg">{departure.trip}</b>
            <span className="text-right text-fg">{departure.due}</span>
            <span className="text-[15px] text-fg-2">{departure.leaves}</span>
            <span className="text-right text-[15px] text-fg-2">
              {departure.taken} de {departure.seats}
            </span>
            <span className="self-center text-[15px]">
              <Status departure={departure} />
            </span>
            <span className="self-center">
              <SeatMap departure={departure} row={index} />
            </span>
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap justify-between gap-x-6 gap-y-1 border-t border-line px-5 py-2.5 text-[14px] text-fg-3 sm:px-6">
        <p className="flex items-center gap-2">
          <span aria-hidden className="h-[9px] w-[7px] rounded-t-[3px] rounded-b-[1px] bg-t1" /> Vendido
          <span aria-hidden className="ml-3 h-[9px] w-[7px] rounded-t-[3px] rounded-b-[1px] bg-t2" /> Asiento por vender
        </p>
        <p>{content.text("nota")}</p>
      </div>
    </Reveal>
  );
}
