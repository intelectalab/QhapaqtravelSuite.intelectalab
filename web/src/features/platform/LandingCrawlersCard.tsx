"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { Bot, BrainCircuit, MessagesSquare, Search, type LucideIcon } from "lucide-react";
import { useState } from "react";
import { saveCrawlerPolicy } from "@/app/plataforma/(consola)/marketing-vitrina/rastreadores/actions";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { InfoTip } from "@/components/ui/InfoTip";
import { SwitchField } from "@/components/ui/SwitchField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import type { CrawlerSettings } from "@/lib/crawlers";
import { toneStyle, type Tone } from "@/lib/tone";

function CrawlerFields({ policy }: { policy: CrawlerSettings }) {
  const product = useProduct();
  const [allow, setAllow] = useState(policy.allow_ai_training);
  return (
    <SwitchField
      label="Permitir rastreadores de entrenamiento de IA"
      name="allow_ai_training"
      checked={allow}
      onCheckedChange={setAllow}
      hint={allow ? `Podrán leer las páginas públicas de ${product.name} para entrenar modelos. Las páginas privadas siguen cerradas.` : "Solo pueden leer /llms.txt. Los buscadores y los asistentes que responden preguntas siguen entrando."}
    />
  );
}

function CrawlerGroup({ icon: Icon, title, text, names, tone, state }: { icon: LucideIcon; title: string; text: string; names: string[]; tone: Tone; state: string }) {
  return (
    <li style={toneStyle(tone)} className="group flex items-start gap-3 rounded-xl border border-line-2 p-3 transition hover:border-line hover:bg-surface-2">
      <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-[color-mix(in_srgb,var(--tint)_14%,transparent)] text-[var(--tint)] transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110">
        <Icon size={16} />
      </span>
      <span className="min-w-0 flex-1">
        <span className="flex items-center gap-1.5 text-[13px] font-semibold">
          {title}
          <InfoTip label={`Rastreadores de ${title.toLowerCase()}`}>{names.join(" · ")}</InfoTip>
        </span>
        <span className="block text-[12.5px] text-fg-2">{text}</span>
      </span>
      <Badge tone={tone}>{state}</Badge>
    </li>
  );
}

export function LandingCrawlersCard({ policy }: { policy: CrawlerSettings }) {
  const product = useProduct();
  const allowed = policy.allow_ai_training;

  return (
    <div className="grid gap-5 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
      <SectionCard
        index={0}
        icon={Bot}
        title={`robots.txt de ${product.name}`}
        updated={policy.updated_at}
        action={
          <EditSection section="landing_crawlers" version={0} action={saveCrawlerPolicy} title="Rastreadores de IA" description={`Decide si los rastreadores que recopilan textos para entrenar modelos de IA pueden leer las páginas públicas de ${product.name}. El cambio se ve en /robots.txt al instante y queda en la auditoría.`}>
            <CrawlerFields policy={policy} />
          </EditSection>
        }
      >
        <FieldList
          fields={[
            { label: "Entrenamiento de IA", value: <Badge tone={allowed ? "ok" : "mute"}>{allowed ? "Permitido" : "Bloqueado"}</Badge> },
            { label: "Buscadores", value: "Permitidos en las páginas públicas" },
            { label: "Asistentes que responden", value: "Permitidos en las páginas públicas" },
            { label: "Siempre cerrado", value: "Consola, portales, API, alta y pagos" },
          ]}
        />
        <p className="mt-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">Bloquear el entrenamiento no saca a {product.name} de Google ni de las respuestas de ChatGPT o Perplexity: esos usan otros rastreadores.</p>
      </SectionCard>
      <Card className="lift">
        <TintCardTitle icon={Search} title="Quién puede leer el sitio" />
        <ul className="mt-1 grid gap-2">
          <CrawlerGroup icon={Search} title="Buscadores" text="Google, Bing y el resto de buscadores." names={["Googlebot", "Bingbot", "y todos los demás"]} tone="ok" state="Entran" />
          <CrawlerGroup icon={MessagesSquare} title="Asistentes que responden" text="Citan la página cuando alguien pregunta." names={policy.answer_crawlers} tone="ok" state="Entran" />
          <CrawlerGroup icon={BrainCircuit} title="Entrenamiento de IA" text="Copian textos para entrenar modelos." names={policy.training_crawlers} tone={allowed ? "ok" : "warn"} state={allowed ? "Entran" : "Solo llms.txt"} />
        </ul>
      </Card>
    </div>
  );
}
