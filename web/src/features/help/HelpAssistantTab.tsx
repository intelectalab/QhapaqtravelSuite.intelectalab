"use client";

import { BookOpen, LifeBuoy, SendHorizontal, Sparkles } from "lucide-react";
import { useState, useTransition, type FormEvent } from "react";
import { useProduct } from "@/components/shell/BrandMark";
import { Button } from "@/components/ui/Button";
import { InfoTip } from "@/components/ui/InfoTip";
import { TextArea } from "@/components/ui/TextArea";
import { withProduct } from "@/lib/brand";
import { cn } from "@/lib/cn";
import { HELP_ASK_URL, type HelpAnswer, type HelpAssistantStatus, type HelpRealm } from "@/lib/help";
import { HelpLinkList } from "./HelpButton";

export type HelpPanelTab = "pantalla" | "preguntar";

const TABS: { id: HelpPanelTab; label: string }[] = [
  { id: "pantalla", label: "Esta pantalla" },
  { id: "preguntar", label: "Preguntar" },
];

export function HelpPanelTabs({ active, onChange }: { active: HelpPanelTab; onChange: (tab: HelpPanelTab) => void }) {
  return (
    <div role="tablist" aria-label="Ayuda" className="mb-5 inline-flex rounded-full border border-line bg-surface p-1 text-[13px]">
      {TABS.map((tab) => (
        <button
          key={tab.id}
          type="button"
          role="tab"
          aria-selected={tab.id === active}
          data-testid={`help-tab:${tab.id}`}
          onClick={() => onChange(tab.id)}
          className={cn("rounded-full px-3.5 py-1.5 font-semibold transition-colors", tab.id === active ? "bg-accent text-white" : "text-fg-2 hover:text-fg")}
        >
          {tab.label}
        </button>
      ))}
    </div>
  );
}

type Reply = { kind: "answer"; answer: HelpAnswer } | { kind: "error"; message: string };

async function ask(question: string, path: string): Promise<Reply> {
  try {
    const response = await fetch(HELP_ASK_URL, { method: "POST", cache: "no-store", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ question, path }) });
    const json = (await response.json().catch(() => null)) as { data?: HelpAnswer; message?: string | null } | null;
    if (response.ok && json?.data) return { kind: "answer", answer: json.data };
    return { kind: "error", message: json?.message ?? "El asistente no pudo responder. Inténtalo de nuevo en un momento." };
  } catch {
    return { kind: "error", message: "El asistente no pudo responder. Revisa tu conexión e inténtalo de nuevo." };
  }
}

export function HelpAssistantTab({ status, path, realm, close }: { status: HelpAssistantStatus; path: string; realm: HelpRealm; close: () => void }) {
  const product = useProduct();
  const [question, setQuestion] = useState("");
  const [asked, setAsked] = useState("");
  const [reply, setReply] = useState<Reply | null>(null);
  const [remaining, setRemaining] = useState(status.remaining_today ?? 0);
  const [pending, startTransition] = useTransition();
  const exhausted = remaining <= 0;

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    const text = question.trim();
    if (text.length < 3 || pending) return;
    startTransition(async () => {
      const next = await ask(text, path);
      setAsked(text);
      setReply(next);
      if (next.kind === "answer") {
        setRemaining(next.answer.remaining_today);
        setQuestion("");
      }
    });
  };

  return (
    <div data-testid="help-assistant" className="flex flex-col gap-5">
      <p className="text-[13px] leading-relaxed text-fg-2">{withProduct("Pregúntale a {asistente} cómo hacer algo en {producto}. Responde solo con los artículos de ayuda que tu rol puede ver y te dice de cuál sacó la respuesta.", product)}</p>
      <form onSubmit={submit} className="flex flex-col gap-3">
        <TextArea label="Tu pregunta" name="question" rows={3} maxLength={500} value={question} onChange={(event) => setQuestion(event.target.value)} placeholder="Por ejemplo: ¿cómo envío una cotización al cliente?" disabled={exhausted} />
        <div className="flex items-center justify-between gap-3">
          <span className="inline-flex items-center gap-1.5 text-[12px] text-fg-3">
            {exhausted ? "Ya usaste tus preguntas de hoy" : `Te quedan ${remaining} ${remaining === 1 ? "pregunta" : "preguntas"} hoy`}
            <InfoTip label="Sobre el límite de preguntas">
              Cada persona tiene {status.daily_limit ?? remaining} preguntas al día, y la agencia un cupo mensual según su plan. Las preguntas que la ayuda no cubre no gastan cupo. La administración ajusta el límite diario en Administración › Reglas de reserva.
            </InfoTip>
          </span>
          <Button type="submit" size="sm" variant="primary" icon={<SendHorizontal size={14} />} disabled={pending || exhausted || question.trim().length < 3} data-testid="help-assistant-ask">
            {pending ? "Buscando…" : "Preguntar"}
          </Button>
        </div>
      </form>
      {reply?.kind === "error" && <p className="rounded-xl border border-[color-mix(in_srgb,var(--bad)_35%,var(--line))] bg-[color-mix(in_srgb,var(--bad)_6%,var(--surface))] px-3.5 py-3 text-[13px] text-fg-2">{reply.message}</p>}
      {reply?.kind === "answer" && (
        <section aria-live="polite" className="flex animate-[rise-in_360ms_cubic-bezier(0.22,1,0.36,1)_backwards] flex-col gap-4">
          <p className="text-[12px] font-semibold text-fg-3">{asked}</p>
          {reply.answer.answered ? (
            <>
              <div data-testid="help-assistant-answer" className="rounded-tile border border-line bg-surface-2 px-4 py-3.5">
                <p className="mb-1.5 inline-flex items-center gap-1.5 text-[12px] font-semibold text-accent">
                  <Sparkles size={13} />
                  {product.assistant}
                </p>
                <p className="whitespace-pre-line text-[13.5px] leading-relaxed">{reply.answer.answer}</p>
              </div>
              <HelpLinkList title="Según estos artículos" items={reply.answer.sources} realm={realm} onOpen={close} />
            </>
          ) : (
            <div data-testid="help-assistant-unknown" className="flex flex-col items-center rounded-[16px] border border-dashed border-line px-6 py-7 text-center">
              <span className="mb-3 grid h-11 w-11 place-items-center rounded-[14px] bg-surface-2 text-fg-3">
                <LifeBuoy size={20} />
              </span>
              <p className="text-[13.5px] font-semibold">No está documentado</p>
              <p className="mt-1 text-[12.5px] leading-relaxed text-fg-3">{reply.answer.message}</p>
              <Button className="mt-4" size="sm" variant="secondary" href={reply.answer.support_path} icon={<BookOpen size={14} />}>
                Ir al centro de ayuda
              </Button>
            </div>
          )}
        </section>
      )}
    </div>
  );
}
