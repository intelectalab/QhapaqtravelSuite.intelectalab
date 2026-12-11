import { ImagePlus, TriangleAlert } from "lucide-react";
import { InfoTip } from "@/components/ui/InfoTip";
import { photoAdvice, type PhotoRule } from "@/lib/carousel";
import { cn } from "@/lib/cn";

export function PhotoAdviceNotice({ visible, rule, forSite, className }: { visible: number; rule: PhotoRule | null | undefined; forSite: boolean; className?: string }) {
  const advice = photoAdvice(visible, rule, forSite);
  if (!advice || !rule) return null;
  const Icon = advice.tone === "bad" ? TriangleAlert : ImagePlus;
  return (
    <div role={advice.tone === "bad" ? "alert" : "status"} data-testid={`photo-advice:${advice.tone}`} className={cn("flex items-start gap-3 rounded-[14px] border px-4 py-3", advice.tone === "bad" ? "border-bad/40 bg-bad/[0.07]" : "border-warn/40 bg-warn/[0.09]", className)}>
      <span className={cn("grid h-9 w-9 flex-none place-items-center rounded-[11px]", advice.tone === "bad" ? "bg-bad/15 text-bad" : "bg-warn/15 text-warn")}>
        <Icon size={17} />
      </span>
      <span className="min-w-0 flex-1 text-[13px]">
        <b className="block font-semibold">{advice.title}</b>
        <span className="text-fg-3">{advice.text}</span>
      </span>
      <InfoTip label="De dónde sale este aviso">
        La spec 15 recomienda 3 fotos visibles por producto publicado en el sitio. El mínimo que bloquea la publicación lo fija tu agencia en Configuración › Catálogo (hoy {rule.minimum === 0 ? "sin mínimo" : `${rule.minimum}`}). Solo cuenta las fotos marcadas como visibles.
      </InfoTip>
    </div>
  );
}
