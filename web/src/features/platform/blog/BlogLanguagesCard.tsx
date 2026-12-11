"use client";

import { Eye, Languages, PenLine, Trash2 } from "lucide-react";
import { useTransition } from "react";
import { deleteTranslation, previewPlatformPost, saveTranslation } from "@/app/plataforma/(consola)/blog/idiomas-actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { toast } from "@/components/ui/Toast";
import { BLOG_LOCALES, type BlogLocale } from "@/lib/blog-locales";
import { formatDateTime } from "@/lib/format";
import type { BlogSiteKey } from "@/lib/platform-blog";
import { ConsoleAction } from "../ConsoleAction";

export interface PostTranslation {
  locale: Exclude<BlogLocale, "es">;
  label: string;
  hreflang: string;
  translated: boolean;
  title: string | null;
  excerpt: string | null;
  body: string | null;
  words: number;
  updated_at: string | null;
}

export interface PostTranslations {
  items: PostTranslation[];
  source: { title: string; words: number };
}

export function PreviewButton({ site, id }: { site: BlogSiteKey; id: string }) {
  const [pending, start] = useTransition();
  const open = () =>
    start(async () => {
      const result = await previewPlatformPost(site, id);
      if ("error" in result) {
        toast(result.error, "bad");
        return;
      }
      window.open(result.url, "_blank", "noopener");
      toast(`Vista previa abierta. El enlace sirve ${result.minutes} minutos y se puede compartir para revisar el borrador.`, "ok");
    });
  return (
    <Button type="button" variant="ghost" size="sm" icon={<Eye size={14} />} onClick={open} disabled={pending}>
      Vista previa
    </Button>
  );
}

function TranslationFields({ item }: { item: PostTranslation }) {
  return (
    <>
      <TextField label="Título" name="title" required minLength={10} maxLength={200} defaultValue={item.title ?? ""} />
      <TextArea label="Resumen" name="excerpt" required minLength={20} maxLength={320} rows={3} defaultValue={item.excerpt ?? ""} hint="Se ve en la lista del blog y en los buscadores." />
      <TextArea label="Texto" name="body" rows={14} defaultValue={item.body ?? ""} hint="Usa el mismo formato del artículo en español: ## para subtítulos, listas y enlaces. Si lo dejas vacío se muestra el texto en español." />
    </>
  );
}

export function BlogTranslationsCard({ site, id, data }: { site: BlogSiteKey; id: string; data: PostTranslations }) {
  return (
    <Card className="lift mt-6">
      <TintCardTitle
        icon={Languages}
        title="Idiomas del artículo"
        aside={<InfoTip>El español es el idioma principal. Cada traducción se publica junto con el artículo en la misma dirección con ?lang=en o ?lang=pt, y los buscadores la reciben en hreflang y en el mapa del sitio. Solo se anuncian los idiomas traducidos.</InfoTip>}
      />
      <ul className="mt-2 grid gap-2">
        <li className="flex flex-wrap items-center gap-3 rounded-[14px] border border-line px-4 py-3">
          <span className="min-w-0 flex-1">
            <b className="block text-[14px] text-fg">{BLOG_LOCALES.es.label}</b>
            <span className="text-[12.5px] text-fg-3">{data.source.words} palabras · idioma principal</span>
          </span>
          <Badge tone="t1">es-PE</Badge>
        </li>
        {data.items.map((item) => (
          <li key={item.locale} className="flex flex-wrap items-center gap-3 rounded-[14px] border border-line px-4 py-3">
            <span className="min-w-0 flex-1">
              <b className="block text-[14px] text-fg">{BLOG_LOCALES[item.locale].label}</b>
              <span className="text-[12.5px] text-fg-3">{item.translated ? `${item.words} palabras${item.updated_at ? ` · ${formatDateTime(item.updated_at)}` : ""}` : "Sin traducir: no se anuncia a los buscadores"}</span>
            </span>
            <Badge tone={item.translated ? "ok" : "mute"}>{item.translated ? item.hreflang : "Pendiente"}</Badge>
            <ConsoleAction id={`traducir-${item.locale}-${id}`} label={item.translated ? "Editar" : "Traducir"} icon={<PenLine size={14} />} variant="ghost" size="sm" title={`Traducción al ${BLOG_LOCALES[item.locale].name}`} description={`Del artículo «${data.source.title}». Se guarda aparte: el texto en español no cambia.`} submitLabel="Guardar traducción" action={saveTranslation} fields={{ site, id, locale: item.locale }}>
              <TranslationFields item={item} />
            </ConsoleAction>
            {item.translated && <ConsoleAction id={`quitar-${item.locale}-${id}`} label="Quitar" icon={<Trash2 size={14} />} variant="ghost" size="sm" title={`Quitar la traducción al ${BLOG_LOCALES[item.locale].name}`} description="Deja de anunciarse a los buscadores y la dirección con ?lang muestra el artículo en español. El cambio queda en la auditoría." submitLabel="Quitar" action={deleteTranslation} fields={{ site, id, locale: item.locale }} />}
          </li>
        ))}
      </ul>
    </Card>
  );
}
