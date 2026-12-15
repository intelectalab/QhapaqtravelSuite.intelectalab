"use client";

import { ArrowUpRight, CircleHelp, Lightbulb } from "lucide-react";
import { useState, useTransition } from "react";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { SidePanel } from "@/components/ui/SidePanel";
import { helpHref, helpRealmOf, type ErrorHelp, type HelpArticle } from "@/lib/help";
import { HelpArticleBody } from "./HelpArticleBody";
import { HelpReading } from "./helpSignals";

type ArticleResult = { kind: "ok"; article: HelpArticle } | { kind: "unavailable" };

async function fetchArticle(url: string, slug: string): Promise<ArticleResult> {
  try {
    const response = await fetch(`${url}?slug=${encodeURIComponent(slug)}`, { cache: "no-store", headers: { Accept: "application/json" } });
    const json = (response.headers.get("content-type") ?? "").includes("application/json");
    if (!response.ok || !json) return { kind: "unavailable" };
    return { kind: "ok", article: (await response.json()) as HelpArticle };
  } catch {
    return { kind: "unavailable" };
  }
}

export function ErrorHelpLink({ help }: { help: ErrorHelp | null | undefined }) {
  const [open, setOpen] = useState(false);
  const [article, setArticle] = useState<HelpArticle | null>(null);
  const [failed, setFailed] = useState(false);
  const [pending, startTransition] = useTransition();

  if (!help) return null;

  const realm = helpRealmOf(help.audience);
  const focus = help.section ? { kind: help.section.kind, index: help.section.index } : null;

  const load = () => {
    setOpen(true);
    if (article?.slug === help.slug) return;
    setFailed(false);
    startTransition(async () => {
      const result = await fetchArticle(realm.articleUrl, help.slug);
      if (result.kind === "ok") setArticle(result.article);
      else setFailed(true);
    });
  };

  return (
    <>
      <button type="button" onClick={load} data-testid="error-help-link" data-slug={help.slug} className="group inline-flex items-center gap-1.5 self-start rounded-md text-[12.5px] font-semibold text-accent underline-offset-4 transition hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent/40">
        <CircleHelp size={14} className="transition-transform duration-300 group-hover:rotate-12 group-hover:scale-110" />
        {help.label}
      </button>
      <SidePanel
        open={open}
        onOpenChange={setOpen}
        title={help.title}
        description={help.label}
        footer={
          <Button variant="primary" size="sm" href={helpHref(realm, help.slug)} icon={<ArrowUpRight size={15} />} data-testid="error-help-center">
            Abrir en el centro de ayuda
          </Button>
        }
      >
        <div data-testid="error-help-panel" data-slug={help.slug} className="flex flex-col gap-5">
          {help.section && (
            <div className="flex items-start gap-3 rounded-[14px] border border-accent/25 bg-accent/[0.06] px-3.5 py-3">
              <span className="grid h-7 w-7 flex-none place-items-center rounded-[9px] bg-accent/10 text-accent">
                <Lightbulb size={15} />
              </span>
              <span className="min-w-0">
                <span className="block text-[12px] font-semibold text-fg-3">Lo que responde a tu caso</span>
                <b className="block text-[13.5px] font-semibold leading-snug" data-testid="error-help-section">
                  {help.section.title}
                </b>
              </span>
            </div>
          )}
          {article ? (
            <>
              <HelpReading realm={realm} slug={article.slug} enabled={open} />
              <Badge tone="t1" dot={false}>
                {article.module}
              </Badge>
              <HelpArticleBody summary={article.summary} steps={article.steps} faqs={article.faqs} focus={focus} compact />
            </>
          ) : (
            <p className="py-8 text-center text-[13px] text-fg-3">{pending || !failed ? "Buscando el artículo…" : "No pudimos cargar el artículo. Ábrelo en el centro de ayuda."}</p>
          )}
        </div>
      </SidePanel>
    </>
  );
}
