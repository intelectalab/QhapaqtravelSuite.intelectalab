"use client";

import { CircleDot, Save } from "lucide-react";
import { useRouter } from "next/navigation";
import { type ReactNode, startTransition, useActionState, useEffect, useState } from "react";
import { ArticleEditor } from "@/components/ui/ArticleEditor";
import { Button } from "@/components/ui/Button";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { toast } from "@/components/ui/Toast";
import { type ArticleImageKit, readingMinutes } from "@/lib/article";
import { cn } from "@/lib/cn";
import { formatDateTime } from "@/lib/format";
import { EDITOR_INITIAL, type EditorResult } from "@/lib/platform-blog";
import { ArticleCover } from "./ArticleCover";

export interface ArticleSummaryField {
  name: string;
  label: string;
  minLength?: number;
  maxLength: number;
  hint: string;
  required?: boolean;
  value?: string | null;
}

interface ArticleFormProps {
  formId: string;
  action: (state: EditorResult, form: FormData) => Promise<EditorResult>;
  hidden: Record<string, string>;
  title?: string;
  titleLimits: { min: number; max: number };
  summary: ArticleSummaryField;
  body?: string | null;
  bodyName?: string;
  minWords?: number;
  bodyHint?: ReactNode;
  updatedAt?: string | null;
  publishedAt?: string | null;
  actions?: ReactNode;
  aside: ReactNode | ((markDirty: () => void) => ReactNode);
  createdHref: (id: string) => string;
  canEdit?: boolean;
  images?: ArticleImageKit;
  cover?: { id?: string | null; alt?: string | null };
}

export function ArticleForm({ formId, action, hidden, title, titleLimits, summary, body, bodyName = "body", minWords, bodyHint, updatedAt, publishedAt, actions, aside, createdHref, canEdit = true, images, cover }: ArticleFormProps) {
  const router = useRouter();
  const [dirty, setDirty] = useState(false);
  const [markdown, setMarkdown] = useState(body ?? "");
  const [summaryText, setSummaryText] = useState(summary.value ?? "");
  const [state, run, pending] = useActionState<EditorResult, FormData>(async (previous, form) => {
    const next = await action(previous, form);
    if (next.done) {
      toast(next.notice ?? "Cambios guardados.", "ok");
      setDirty(false);
      if (!hidden.id && next.id) router.replace(createdHref(next.id));
      else router.refresh();
    } else if (next.message) {
      toast(next.message, "bad");
    }
    return next;
  }, EDITOR_INITIAL);

  useEffect(() => {
    if (!dirty) return;
    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener("beforeunload", warn);
    return () => window.removeEventListener("beforeunload", warn);
  }, [dirty]);

  const meta = [`${readingMinutes(markdown)} min de lectura`, updatedAt ? `editado el ${formatDateTime(updatedAt)}` : "sin guardar todavía", publishedAt ? `publicado el ${formatDateTime(publishedAt)}` : null].filter(Boolean).join(" · ");

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="flex items-center gap-2 text-[13px] text-fg-3">
          {meta}
          {dirty && (
            <span className="inline-flex items-center gap-1 rounded-full bg-warn/12 px-2 py-0.5 text-[12px] font-semibold text-warn">
              <CircleDot size={11} /> Cambios sin guardar
            </span>
          )}
        </p>
        <div className="flex flex-wrap items-center gap-2">
          {actions}
          {canEdit && (
            <Button type="submit" form={formId} variant="primary" icon={<Save size={16} />} disabled={pending} data-testid="article-save">
              {pending ? "Guardando…" : hidden.id ? "Guardar" : "Crear borrador"}
            </Button>
          )}
        </div>
      </div>
      <form
        id={formId}
        onInput={() => setDirty(true)}
        onSubmit={(event) => {
          event.preventDefault();
          const data = new FormData(event.currentTarget);
          startTransition(() => run(data));
        }}
        className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_340px]"
      >
        {Object.entries(hidden).map(([name, value]) => <input key={name} type="hidden" name={name} value={value} />)}
        <fieldset disabled={!canEdit} className="flex min-w-0 flex-col gap-4">
          <TextField label="Título" name="title" required minLength={titleLimits.min} maxLength={titleLimits.max} defaultValue={title} className="[&_input]:h-12 [&_input]:text-[17px] [&_input]:font-semibold" />
          <TextArea
            label={summary.label}
            name={summary.name}
            rows={2}
            required={summary.required}
            minLength={summary.minLength}
            maxLength={summary.maxLength}
            value={summaryText}
            onChange={(event) => setSummaryText(event.target.value)}
            hint={
              <span className="flex justify-between gap-3">
                <span>{summary.minLength ? `Mínimo ${summary.minLength} caracteres. ` : ""}{summary.hint}</span>
                <span className={cn("font-mono", (summaryText.length > summary.maxLength * 0.95 || (summaryText.length > 0 && summaryText.trim().length < (summary.minLength ?? 0))) && "text-warn")}>{summaryText.length}/{summary.maxLength}</span>
              </span>
            }
          />
          <ArticleEditor
            name={bodyName}
            label="Contenido"
            defaultValue={body}
            minWords={minWords}
            hint={bodyHint}
            images={images}
            onChange={(next) => {
              setMarkdown(next);
              setDirty(true);
            }}
          />
          {state.message && <p role="alert" className="rounded-control border border-bad/30 bg-bad/8 px-3.5 py-2.5 text-[13px] text-bad">{state.message}</p>}
        </fieldset>
        <fieldset disabled={!canEdit} className="flex min-w-0 flex-col gap-4 xl:sticky xl:top-20">
          {images && <ArticleCover images={images} defaultId={cover?.id} defaultAlt={cover?.alt} onChange={() => setDirty(true)} />}
          {typeof aside === "function" ? aside(() => setDirty(true)) : aside}
        </fieldset>
      </form>
    </div>
  );
}

export function AsideCard({ title, info, children }: { title: string; info?: ReactNode; children: ReactNode }) {
  return (
    <section className="flex flex-col gap-4 rounded-card border border-line bg-surface p-4 shadow-card">
      <h2 className="flex items-center gap-1.5 text-[14px] font-semibold text-fg">
        {title}
        {info}
      </h2>
      {children}
    </section>
  );
}
