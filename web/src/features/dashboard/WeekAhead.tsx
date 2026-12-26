import Link from "next/link";
import { Card } from "@/components/ui/Card";
import { cn } from "@/lib/cn";
import type { DepartureRow } from "@/lib/dashboard";
import { capitalize } from "@/lib/format";
import { PanelLink, type CanOpen } from "./DashboardBlocks";

const DAYS = 7;

function addDays(iso: string, days: number): string {
  const date = new Date(`${iso}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + days);
  return date.toISOString().slice(0, 10);
}

const weekday = (iso: string) => capitalize(new Intl.DateTimeFormat("es-PE", { weekday: "short", timeZone: "UTC" }).format(new Date(`${iso}T12:00:00Z`)).replace(".", ""));

function Departure({ row, can }: { row: DepartureRow; can: CanOpen }) {
  const free = Math.max(0, row.capacity - row.sold);
  const pct = row.capacity > 0 ? Math.min(100, (row.sold / row.capacity) * 100) : 0;
  const body = (
    <>
      <span className="flex items-baseline justify-between gap-2 text-[12.5px] text-fg-3">
        {row.time ?? "Sin hora"}
        <b className="font-semibold text-fg">
          {row.sold}/{row.capacity}
        </b>
      </span>
      <b className="mt-0.5 line-clamp-2 block text-[13.5px] font-semibold leading-snug text-fg">{row.product}</b>
      <span aria-hidden className="mt-2 flex h-1.5 overflow-hidden rounded-full bg-t2">
        <span className="h-full bg-t1" style={{ width: `${pct}%` }} />
      </span>
      <span className="mt-1.5 block text-[12.5px] text-fg-2">{free === 0 ? "Completa" : `${free} por vender`}</span>
      <span className={cn("block truncate text-[12.5px]", row.guide ? "text-fg-3" : "font-semibold text-bad")}>{row.guide ?? "Sin guía"}</span>
    </>
  );
  const shell = "block rounded-[10px] border border-line bg-surface p-2.5";
  return can("/catalogo/salidas") ? (
    <Link href="/catalogo/salidas" className={cn(shell, "transition-colors hover:border-accent/40")}>
      {body}
    </Link>
  ) : (
    <div className={shell}>{body}</div>
  );
}

export function WeekAhead({ today, rows, can }: { today: string; rows: DepartureRow[]; can: CanOpen }) {
  const days = Array.from({ length: DAYS }, (_, index) => {
    const date = addDays(today, index);
    return { date, name: index === 0 ? "Hoy" : index === 1 ? "Mañana" : weekday(date), rows: rows.filter((row) => row.date === date).sort((a, b) => (a.time ?? "").localeCompare(b.time ?? "")) };
  });
  const total = days.reduce((sum, day) => sum + day.rows.length, 0);
  return (
    <Card padded={false} className="overflow-hidden">
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 pb-3 pt-4">
        <h3 className="text-[16px] font-semibold text-title">Salidas de los próximos 7 días</h3>
        <p className="flex items-center gap-4 text-[12.5px] text-fg-3">
          <span className="flex items-center gap-1.5">
            <span aria-hidden className="h-2 w-4 rounded-full bg-t1" /> Vendido
          </span>
          <span className="flex items-center gap-1.5">
            <span aria-hidden className="h-2 w-4 rounded-full bg-t2" /> Por vender
          </span>
          <PanelLink href="/operaciones/calendario" can={can}>
            Ver calendario
          </PanelLink>
        </p>
      </div>
      {total === 0 ? (
        <p className="border-t border-line-2 px-5 py-8 text-center text-[14px] text-fg-3">No hay salidas programadas esta semana.</p>
      ) : (
        <ol className="grid border-t border-line-2 md:grid-cols-7">
          {days.map((day) => (
            <li key={day.date} className={cn("min-w-0 border-line-2 p-2.5 max-md:border-b md:border-l md:first:border-l-0", day.rows.length === 0 && "max-md:hidden")}>
              <p className={cn("mb-2 px-0.5 text-[13px]", day.name === "Hoy" ? "font-bold text-accent" : "font-semibold text-fg-2")}>
                {day.name} <span className="font-normal text-fg-3">{Number(day.date.slice(8))}</span>
              </p>
              <div className="grid gap-2">
                {day.rows.map((row) => (
                  <Departure key={row.ref} row={row} can={can} />
                ))}
              </div>
            </li>
          ))}
        </ol>
      )}
    </Card>
  );
}
