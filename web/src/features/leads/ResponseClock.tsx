import { Timer, TimerOff } from "lucide-react";
import { Badge } from "@/components/ui/Badge";
import { formatDateTime, TIME_ZONE } from "@/lib/format";
import { formatMinutes, type ResponseClock } from "@/lib/leads";

const day = (iso: string) => new Date(iso).toLocaleDateString("en-CA", { timeZone: TIME_ZONE });

const dueText = (iso: string) =>
  day(iso) === day(new Date().toISOString()) ? new Intl.DateTimeFormat("es-PE", { hour: "2-digit", minute: "2-digit", hourCycle: "h23", timeZone: TIME_ZONE }).format(new Date(iso)) : formatDateTime(iso, false);

export const clockStageLabel = (clock: ResponseClock) => (clock.stage === "despacho" ? "Sin despachar" : "Sin primer contacto");

export function clockSummary(clock: ResponseClock) {
  const what = clock.stage === "despacho" ? "asignarla a un asesor" : "el primer contacto";
  return `${clock.late ? "Pasó el plazo de" : "Tiene"} ${formatMinutes(clock.minutes)} para ${what}${clock.late ? "" : `: vence el ${formatDateTime(clock.due_at, false)}`}.`;
}

export function ResponseClockBadge({ clock }: { clock: ResponseClock | null }) {
  if (!clock) return null;
  return (
    <span title={clockSummary(clock)} className="inline-flex">
      <Badge tone={clock.late ? "bad" : "sun"} dot={false} testId={`lead-clock:${clock.stage}`}>
        {clock.late ? <TimerOff size={12} /> : <Timer size={12} />}
        {clock.late ? "Fuera de plazo" : `Vence ${dueText(clock.due_at)}`}
        {clock.late && clock.escalated && <span className="-ml-1 max-sm:hidden">, escalada</span>}
      </Badge>
    </span>
  );
}
