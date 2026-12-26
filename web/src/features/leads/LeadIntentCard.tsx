import { Compass } from "lucide-react";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { TintCardTitle } from "@/components/ui/Tinted";
import { INTENT_LEVEL, type LeadIntent } from "@/lib/leads";
import { toneStyle } from "@/lib/tone";

export function LeadIntentCard({ intent }: { intent: LeadIntent }) {
  const level = INTENT_LEVEL[intent.level];
  return (
    <Card>
      <TintCardTitle
        icon={Compass}
        title="Por qué tiene esta intención"
        aside={
          <InfoTip label="De dónde sale">
            <p>Suma de cinco señales que ya están en la consulta y en el historial de la agencia: cuándo viaja, cuántos son, si ya compró antes, cuánto se vende típicamente a ese destino y por dónde llegó. Los pesos se ajustan en Consultas › Ajustes. No reemplaza la calificación.</p>
          </InfoTip>
        }
      />
      <p className="mb-3 flex items-baseline gap-2" style={toneStyle(level.tone)}>
        <b className="font-mono text-[26px] font-bold text-[var(--tint)]">{intent.score}</b>
        <span className="text-[13px] text-fg-3">de 100 · {level.label}</span>
      </p>
      <ul className="flex flex-col gap-2.5" data-testid="lead-intent-signals">
        {intent.signals.map((signal) => (
          <li key={signal.key} className="group grid grid-cols-[minmax(0,1fr)_88px_40px] items-center gap-3 text-[13px]">
            <span className="min-w-0">
              <span className="block font-medium">{signal.label}</span>
              <span className="block truncate text-[12px] text-fg-3" title={signal.detail}>
                {signal.detail}
              </span>
            </span>
            <span className="h-2 overflow-hidden rounded-full bg-surface-2">
              <span
                className="block h-full origin-left rounded-full bg-[var(--tint)] transition-[filter] group-hover:brightness-110 motion-safe:animate-[fill-x_700ms_cubic-bezier(0.4,0,0.2,1)_backwards]"
                style={{ width: signal.max > 0 ? `${(signal.points / signal.max) * 100}%` : "0%" }}
              />
            </span>
            <b className={signal.points > 0 ? "text-right font-mono text-[12.5px]" : "text-right font-mono text-[12.5px] text-fg-3"}>+{signal.points}</b>
          </li>
        ))}
      </ul>
    </Card>
  );
}
