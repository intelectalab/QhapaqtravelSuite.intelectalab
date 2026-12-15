"use client";

import { ArrowRight, BookOpen, Check, Footprints } from "lucide-react";
import Link from "next/link";
import { useState, useTransition } from "react";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { TintCardTitle } from "@/components/ui/Tinted";
import { RISE } from "@/features/admin/AdminParts";
import type { StepResult } from "@/lib/server/resource";
import { cn } from "@/lib/cn";
import { AGENCY_HELP, helpHref, type FirstStepsList } from "@/lib/help";

export function FirstStepsCard({ list, dismiss }: { list: FirstStepsList | null; dismiss: () => Promise<StepResult> }) {
  const [hidden, setHidden] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, startTransition] = useTransition();

  if (!list || hidden || list.steps.length === 0) return null;

  const onDismiss = () =>
    startTransition(async () => {
      const result = await dismiss();
      if (result.done) setHidden(true);
      else setMessage(result.message);
    });

  return (
    <div className={`${RISE} mb-5`} data-testid="first-steps">
      <Card>
        <TintCardTitle
          icon={Footprints}
          title="Primeros pasos"
          aside={
            <span className="flex items-center gap-2.5">
              <span className="flex items-center gap-1.5 text-[12.5px] text-fg-3">
                {list.done} de {list.total}
                <InfoTip>Cada paso se marca solo cuando haces la acción en el sistema, no al leer su ayuda. Sale de tu propio historial en la auditoría. Cuando completes todos, la lista desaparece; si la descartas, no vuelve.</InfoTip>
              </span>
              <Button variant="ghost" size="sm" onClick={onDismiss} disabled={pending} data-testid="first-steps-dismiss">
                Descartar
              </Button>
            </span>
          }
        />
        <div className="mb-3.5 h-1.5 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuemin={0} aria-valuemax={list.total} aria-valuenow={list.done} aria-label="Avance de tus primeros pasos">
          <div className="h-full rounded-full bg-brand transition-[width] duration-700" style={{ width: `${Math.round((list.done / list.total) * 100)}%` }} />
        </div>
        {message && <p className="mb-2.5 text-[12.5px] text-bad">{message}</p>}
        <ol className="grid gap-1.5 lg:grid-cols-2">
          {list.steps.map((step, index) => (
            <li key={step.key} data-testid={`first-step:${step.key}`} data-done={step.done ? "1" : "0"} className="group flex items-start gap-3 rounded-[12px] px-2.5 py-2.5 transition hover:bg-surface-2">
              <span className={cn("mt-0.5 grid h-6 w-6 flex-none place-items-center rounded-full text-[11.5px] font-semibold transition", step.done ? "bg-ok text-white" : "border border-line text-fg-3 group-hover:border-accent/50 group-hover:text-accent")}>
                {step.done ? <Check size={13} strokeWidth={2.6} /> : index + 1}
              </span>
              <span className="min-w-0 flex-1">
                {step.done ? (
                  <b className="block text-[13.5px] font-semibold text-fg-3">{step.title}</b>
                ) : (
                  <Link href={step.href} className="inline-flex items-center gap-1.5 text-[13.5px] font-semibold text-fg transition hover:text-accent">
                    {step.title}
                    <ArrowRight size={13} className="opacity-0 transition group-hover:translate-x-0.5 group-hover:opacity-100" />
                  </Link>
                )}
                <span className="block text-[12.5px] text-fg-3">{step.hint}</span>
                {step.help && !step.done && (
                  <Link href={helpHref(AGENCY_HELP, step.help.slug)} className="mt-1 inline-flex items-center gap-1 text-[12px] font-semibold text-accent underline-offset-4 hover:underline">
                    <BookOpen size={12} />
                    Cómo se hace
                  </Link>
                )}
              </span>
            </li>
          ))}
        </ol>
      </Card>
    </div>
  );
}
