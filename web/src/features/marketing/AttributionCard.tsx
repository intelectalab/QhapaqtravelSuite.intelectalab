import { Flag, Megaphone, MousePointerClick } from "lucide-react";
import type { LucideIcon } from "lucide-react";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { TintCardTitle } from "@/components/ui/Tinted";
import type { AttributionTouchView, AttributionView } from "@/lib/attribution";
import { cn } from "@/lib/cn";
import { formatDateTime } from "@/lib/format";

const CLICKS: Record<string, string> = { gclid: "clic de Google Ads", fbclid: "clic de Meta", ttclid: "clic de TikTok" };

function TouchRow({ icon: Icon, title, touch, last }: { icon: LucideIcon; title: string; touch: AttributionTouchView; last?: boolean }) {
  const details = [touch.term ? `Término: ${touch.term}` : null, touch.content ? `Anuncio: ${touch.content}` : null, touch.click ? CLICKS[touch.click] : null, touch.landing ? `Llegó a ${touch.landing}` : null].filter(Boolean);
  return (
    <li className="relative flex gap-3">
      <span className="relative flex flex-col items-center">
        <span className="grid h-8 w-8 flex-none place-items-center rounded-full bg-[color-mix(in_srgb,var(--tint)_14%,transparent)] text-[var(--tint)]">
          <Icon size={15} />
        </span>
        {!last && <span className="mt-1 w-px flex-1 bg-line" />}
      </span>
      <div className={cn("min-w-0 flex-1", !last && "pb-4")}>
        <p className="text-[12px] font-medium text-fg-3">
          {title} · {formatDateTime(touch.at, false)}
        </p>
        <p className="mt-0.5 truncate text-[14px] font-semibold text-fg">{touch.campaign ?? "Sin campaña"}</p>
        <p className="text-[13px] text-fg-2">{touch.label}</p>
        {details.length > 0 && <p className="mt-1 text-[12px] text-fg-3">{details.join(" · ")}</p>}
      </div>
    </li>
  );
}

export function AttributionCard({ attribution, note }: { attribution: AttributionView | null; note: string }) {
  return (
    <Card>
      <TintCardTitle
        icon={Megaphone}
        title="Origen"
        aside={
          <InfoTip label="De dónde sale el origen">
            <p>Fuente, medio y campaña con que la persona llegó al sitio, al widget o al chat, tomados de los parámetros del anuncio o de la página de procedencia. Se guardan el primer y el último contacto. {note}</p>
          </InfoTip>
        }
      />
      {attribution?.last ? (
        <ul className="flex flex-col">
          {attribution.same || !attribution.first ? (
            <TouchRow icon={MousePointerClick} title="Primer y último contacto" touch={attribution.last} last />
          ) : (
            <>
              <TouchRow icon={Flag} title="Primer contacto" touch={attribution.first} />
              <TouchRow icon={MousePointerClick} title="Último contacto" touch={attribution.last} last />
            </>
          )}
        </ul>
      ) : (
        <p className="text-[13.5px] text-fg-2">Sin origen registrado. Llegó por un canal que no envía campaña, como un registro manual, una llamada o un correo directo.</p>
      )}
    </Card>
  );
}
