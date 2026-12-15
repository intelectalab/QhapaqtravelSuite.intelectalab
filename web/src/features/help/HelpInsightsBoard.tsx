"use client";

import { BookOpen, Check, MousePointerClick, SearchX, TimerOff } from "lucide-react";
import Link from "next/link";
import { useState, useTransition, type ReactNode } from "react";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { TintCardTitle } from "@/components/ui/Tinted";
import { RISE } from "@/features/admin/AdminParts";
import type { StepResult } from "@/lib/server/resource";
import { formatDate } from "@/lib/format";
import { AGENCY_HELP, helpHref, type HelpInsights } from "@/lib/help";

function Meter({ value, max, tone = "bg-accent" }: { value: number; max: number; tone?: string }) {
  return (
    <span className="block h-1.5 w-full overflow-hidden rounded-full bg-surface-2">
      <span className={`block h-full rounded-full ${tone} transition-[width] duration-700`} style={{ width: `${Math.max(4, Math.round((value / Math.max(1, max)) * 100))}%` }} />
    </span>
  );
}

function Empty({ icon, title, text }: { icon: ReactNode; title: string; text: string }) {
  return (
    <div className="flex flex-col items-center rounded-[16px] border border-dashed border-line px-6 py-9 text-center">
      <span className="mb-3 grid h-11 w-11 place-items-center rounded-[14px] bg-surface-2 text-fg-3">{icon}</span>
      <p className="text-[13.5px] font-semibold">{title}</p>
      <p className="mt-1 max-w-[46ch] text-[12.5px] text-fg-3">{text}</p>
    </div>
  );
}

function Searches({ insights, resolve }: { insights: HelpInsights; resolve: (query: string) => Promise<StepResult> }) {
  const [gone, setGone] = useState<string[]>([]);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, startTransition] = useTransition();
  const rows = insights.searches.filter((row) => !gone.includes(row.query));
  const max = Math.max(1, ...rows.map((row) => row.hits));

  const attend = (query: string) =>
    startTransition(async () => {
      const result = await resolve(query);
      if (result.done) setGone((current) => [...current, query]);
      else setMessage(result.message);
    });

  return (
    <Card className="lg:row-span-2">
      <TintCardTitle
        icon={SearchX}
        title="Búsquedas sin resultado"
        aside={
          <span className="flex items-center gap-1.5 text-[12.5px] text-fg-3">
            {insights.totals.zero_search} en el periodo
            <InfoTip>Lo que se escribió en el centro de ayuda o se le preguntó al asistente y no encontró ningún artículo. Se guarda el texto sin tildes ni mayúsculas, el rol y el día; nunca quién buscó. No se guardan textos con correos, números de documento o códigos. Marca una búsqueda como atendida cuando escribas o ajustes su artículo: si alguien la vuelve a buscar sin éxito, regresa a la lista.</InfoTip>
          </span>
        }
      />
      {message && <p className="mb-2.5 text-[12.5px] text-bad">{message}</p>}
      {rows.length === 0 ? (
        <Empty icon={<SearchX size={20} />} title="Todavía no hay búsquedas sin resultado" text="Cuando alguien busque en el centro de ayuda algo que no está, aparecerá aquí con sus propias palabras." />
      ) : (
        <ul className="flex flex-col gap-1.5" data-testid="help-insights-searches">
          {rows.map((row) => (
            <li key={row.query} className="group rounded-[12px] border border-line-2 px-3.5 py-2.5 transition hover:-translate-y-px hover:border-accent/35 hover:bg-surface-2">
              <div className="flex items-center gap-3">
                <span className="min-w-0 flex-1">
                  <b className="block break-words text-[13.5px] font-semibold">«{row.query}»</b>
                  <span className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11.5px] text-fg-3">
                    {row.roles.map((role) => (
                      <Badge key={role} tone="mute" dot={false}>
                        {role}
                      </Badge>
                    ))}
                    <span>
                      {row.sources.join(" y ")} · última vez {formatDate(row.last_day)}
                    </span>
                  </span>
                </span>
                <span className="w-[64px] flex-none text-right">
                  <b className="block font-mono text-[14px] font-semibold">{row.hits}</b>
                  <Meter value={row.hits} max={max} tone="bg-warn" />
                </span>
                <Button variant="ghost" size="sm" icon={<Check size={14} />} disabled={pending} onClick={() => attend(row.query)} data-testid={`help-insights-resolve:${row.query}`}>
                  Atendida
                </Button>
              </div>
            </li>
          ))}
        </ul>
      )}
      {insights.totals.resolved > 0 && <p className="mt-3 text-[12px] text-fg-3">{insights.totals.resolved === 1 ? "1 búsqueda marcada como atendida" : `${insights.totals.resolved} búsquedas marcadas como atendidas`} en este periodo.</p>}
    </Card>
  );
}

function Screens({ insights }: { insights: HelpInsights }) {
  const max = Math.max(1, ...insights.screens.map((row) => row.hits));
  return (
    <Card>
      <TintCardTitle
        icon={MousePointerClick}
        title="Pantallas que más piden ayuda"
        aside={
          <span className="flex items-center gap-1.5 text-[12.5px] text-fg-3">
            {insights.totals.panel} aperturas
            <InfoTip>Cuántas veces se abrió el botón de ayuda de la barra superior en cada pantalla. Una pantalla que se lleva muchas aperturas no se explica sola: a veces conviene ajustarla antes que escribir otro artículo.</InfoTip>
          </span>
        }
      />
      {insights.screens.length === 0 ? (
        <Empty icon={<MousePointerClick size={20} />} title="Nadie abrió todavía el panel de ayuda" text="Las pantallas aparecerán aquí a medida que tu equipo use el botón de ayuda." />
      ) : (
        <ul className="flex flex-col gap-2.5" data-testid="help-insights-screens">
          {insights.screens.map((row) => (
            <li key={row.path}>
              <Link href={row.path} className="group block rounded-[10px] px-1.5 py-1 transition hover:bg-surface-2">
                <span className="mb-1 flex items-baseline justify-between gap-3">
                  <span className="min-w-0 truncate text-[13px] font-semibold group-hover:text-accent">{row.title ?? row.path}</span>
                  <b className="flex-none font-mono text-[13px]">{row.hits}</b>
                </span>
                <Meter value={row.hits} max={max} />
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

function Articles({ insights }: { insights: HelpInsights }) {
  return (
    <Card>
      <TintCardTitle
        icon={TimerOff}
        title="Artículos que se cierran rápido"
        aside={
          <span className="flex items-center gap-1.5 text-[12.5px] text-fg-3">
            {insights.totals.article_quick_exit} de {insights.totals.article_open}
            <InfoTip>Artículos abiertos y cerrados en menos de {insights.quick_exit_seconds} segundos, frente a todas sus aperturas en el centro de ayuda o desde un aviso de error. Un porcentaje alto suele decir que el título promete algo que el artículo no responde.</InfoTip>
          </span>
        }
      />
      {insights.articles.length === 0 ? (
        <Empty icon={<TimerOff size={20} />} title="Ningún artículo se cerró rápido" text={`Aquí aparecen los artículos que alguien cerró en menos de ${insights.quick_exit_seconds} segundos.`} />
      ) : (
        <ul className="flex flex-col gap-2.5" data-testid="help-insights-articles">
          {insights.articles.map((row) => (
            <li key={row.slug}>
              <Link href={helpHref(AGENCY_HELP, row.slug)} className="group block rounded-[10px] px-1.5 py-1 transition hover:bg-surface-2">
                <span className="mb-1 flex items-baseline justify-between gap-3">
                  <span className="flex min-w-0 items-center gap-1.5 truncate text-[13px] font-semibold group-hover:text-accent">
                    <BookOpen size={13} className="flex-none text-fg-3" />
                    <span className="truncate">{row.title ?? row.slug}</span>
                  </span>
                  <span className="flex-none text-[12px] text-fg-3">
                    <b className="font-mono text-[13px] text-fg">{row.rate} %</b> · {row.quick} de {row.opens}
                  </span>
                </span>
                <Meter value={row.rate} max={100} tone="bg-bad" />
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

export function HelpInsightsBoard({ insights, resolve }: { insights: HelpInsights; resolve: (query: string) => Promise<StepResult> }) {
  return (
    <div className={`${RISE} grid items-start gap-4 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]`} data-testid="help-insights">
      <Searches insights={insights} resolve={resolve} />
      <Screens insights={insights} />
      <Articles insights={insights} />
    </div>
  );
}
