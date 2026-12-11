"use client";

import { CircleCheck, ExternalLink, EyeOff, FilePen, Globe, Plus, Search, SendHorizontal } from "lucide-react";
import Link from "next/link";
import { type ReactNode, useState } from "react";
import { saveArticle, uploadArticleImage } from "@/app/(backoffice)/canales/blog/actions";
import { ArticleForm, AsideCard } from "@/components/blog/ArticleForm";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, MetricFilter } from "@/components/table/types";
import { Button } from "@/components/ui/Button";
import { InfoTip } from "@/components/ui/InfoTip";
import { SelectField } from "@/components/ui/SelectField";
import { TextField } from "@/components/ui/TextField";
import { type ArticleImageKit, countWords } from "@/lib/article";
import { CMS_FLOW, channelStatus, type CmsContent, type CmsOverview } from "@/lib/channels";
import { formatDate, formatDateTime, formatNumber } from "@/lib/format";
import { ChannelBadge, Timeline } from "./ChannelUi";
import { ArchiveAction, TransitionAction } from "./CmsContents";

export const AGENCY_IMAGES: ArticleImageKit = { src: (id) => `/canales/blog/imagen/${encodeURIComponent(id)}`, upload: uploadArticleImage };


const editorHref = (code?: string) => `/canales/blog/${code ? encodeURIComponent(code) : "nuevo"}`;

const FLOW_CARD: Record<string, { icon: ReactNode; info: string }> = {
  borrador: { icon: <FilePen size={19} />, info: "Artículos en preparación que todavía no se envían a revisión." },
  en_revision: { icon: <SendHorizontal size={19} />, info: "Artículos enviados a revisión que esperan a un editor." },
  aprobado: { icon: <CircleCheck size={19} />, info: "Artículos aprobados listos para publicar. Para publicar hace falta el título SEO." },
  publicado: { icon: <Globe size={19} />, info: "Artículos visibles en el blog de tu sitio web." },
  despublicado: { icon: <EyeOff size={19} />, info: "Artículos retirados del sitio. El motivo queda en la bitácora." },
};

export function AgencyPostsTable({ overview }: { overview: CmsOverview }) {
  const columns: Column<CmsContent>[] = [
    {
      id: "title",
      header: "Artículo",
      mobile: "title",
      cell: (row) => (
        <span className="flex max-w-[460px] flex-col whitespace-normal">
          <Link href={editorHref(row.code)} className="text-[13.5px] font-semibold leading-snug text-fg hover:text-accent">{row.title}</Link>
          <small className="text-[12px] text-fg-3">/blog/{row.slug}</small>
        </span>
      ),
    },
    { id: "category", header: "Categoría", wideOnly: true, cell: (row) => (row.category ? <span className={row.category.archived ? "text-[12.5px] text-fg-3" : "text-[12.5px] text-fg-2"}>{row.category.name}</span> : <span className="text-[12.5px] text-fg-3">Sin categoría</span>) },
    { id: "languages", header: "Idiomas", wideOnly: true, cell: (row) => <span className="font-mono text-[12px] uppercase text-fg-2">{["es", ...(row.translations ?? [])].join(" · ")}</span> },
    { id: "words", header: "Palabras", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px]">{formatNumber(countWords(row.body))}</span> },
    { id: "seo", header: "Título SEO", wideOnly: true, cell: (row) => (row.seo_title ? <span className="text-[12.5px] text-fg-2">{row.seo_title}</span> : <span className="text-[12.5px] font-medium text-warn">Falta para publicar</span>) },
    { id: "updated", header: "Actualizado", wideOnly: true, cell: (row) => <span className="whitespace-nowrap text-[12.5px] text-fg-2">{row.author} · {formatDate(row.updated_at)}</span> },
    { id: "status", header: "Estado", mobile: "detail", cell: (row) => <ChannelBadge status={row.status} /> },
    {
      id: "actions",
      header: "",
      cell: (row) => (
        <RowActions>
          {overview.can_publish && row.next.map((to) => <TransitionAction key={to} content={row} to={to} />)}
          <RowIcon tone="view" label="Ver artículo" href={editorHref(row.code)} />
          {overview.can_publish && <ArchiveAction content={row} />}
        </RowActions>
      ),
    },
  ];
  const metrics: MetricFilter<CmsContent>[] = CMS_FLOW.map((status) => ({ id: status, label: channelStatus(status).label, tone: channelStatus(status).tone, icon: FLOW_CARD[status].icon, info: <p>{FLOW_CARD[status].info}</p>, matches: (row: CmsContent) => row.status === status }));
  return (
    <DataTable
      screen="canales-blog"
      rows={overview.items}
      columns={columns}
      getKey={(row) => row.code}
      entityLabel="artículos"
      searchText={(row) => `${row.title} ${row.slug} ${row.author} ${row.code}`}
      searchPlaceholder="Buscar título, URL o autor"
      metrics={metrics}
      filters={[
        { id: "status", label: "Estado", options: CMS_FLOW.map((value) => ({ value, label: channelStatus(value).label })), value: (row) => row.status },
        { id: "category", label: "Categoría", options: [...(overview.categories ?? []).map((category) => ({ value: category.id, label: category.name })), { value: "ninguna", label: "Sin categoría" }], value: (row) => row.category_id ?? "ninguna" },
        { id: "language", label: "Traducción", options: [{ value: "traducido", label: "Traducido al inglés" }, { value: "pendiente", label: "Solo en español" }], value: (row) => ((row.translations ?? []).length > 0 ? "traducido" : "pendiente") },
      ]}
      sorts={[{ id: "updated", label: "Actualización", type: "date", value: (row) => row.updated_at }, { id: "title", label: "Título", value: (row) => row.title }]}
      toolbarEnd={overview.can_publish ? <Button href={editorHref()} variant="primary" icon={<Plus size={16} />} iconOnlyOnMobile>Nuevo artículo</Button> : undefined}
      emptyTitle="Aún no hay artículos"
    />
  );
}

export function AgencyPostEditor({ overview, post, publicHref }: { overview: CmsOverview; post?: CmsContent; publicHref: string | null }) {
  const webChannels = overview.channels.filter((channel) => channel.includes("Web"));
  const [channel, setChannel] = useState(post?.channel ?? webChannels[0] ?? overview.channels[0] ?? "Web");
  const [category, setCategory] = useState(post?.category_id ?? "");
  const categories = [...(overview.categories ?? []).map((item) => ({ value: item.id, label: item.name })), ...(post?.category?.archived ? [{ value: post.category.id, label: `${post.category.name} (archivada)` }] : [])];

  return (
    <ArticleForm
      formId={post ? `blog-${post.code}` : "blog-nuevo"}
      action={saveArticle}
      hidden={post ? { code: post.code, id: post.code, lock_version: String(post.lock_version) } : {}}
      images={AGENCY_IMAGES}
      cover={{ id: post?.cover_image_id, alt: post?.cover_alt }}
      title={post?.title}
      titleLimits={{ min: 3, max: 200 }}
      summary={{ name: "seo_description", label: "Resumen", maxLength: 160, value: post?.seo_description, hint: "Se ve en la lista del blog y en los buscadores." }}
      body={post?.body}
      updatedAt={post?.updated_at}
      publishedAt={post?.published_at}
      canEdit={overview.can_publish}
      createdHref={(code) => editorHref(code)}
      actions={
        post && (
          <>
            <ChannelBadge status={post.status} />
            {publicHref && (
              <Button href={publicHref} target="_blank" variant="ghost" size="sm" icon={<ExternalLink size={14} />}>
                Ver en el sitio
              </Button>
            )}
            {overview.can_publish && post.next.map((to) => <TransitionAction key={to} content={post} to={to} />)}
          </>
        )
      }
      aside={(markDirty) => (
        <>
          <AsideCard title="Buscadores" info={<InfoTip>El título SEO es obligatorio para publicar. Es lo que aparece en Google; hasta 60 caracteres.</InfoTip>}>
            <TextField label="Título SEO" name="seo_title" maxLength={60} defaultValue={post?.seo_title ?? ""} icon={<Search size={17} />} />
            <TextField label="Dirección" name="slug" maxLength={60} defaultValue={post?.slug ?? ""} hint="Se arma del título si la dejas vacía." />
          </AsideCard>
          <AsideCard title="Dónde se muestra">
            <SelectField
              label="Canal"
              name="channel"
              options={overview.channels.map((value) => ({ value, label: value }))}
              value={channel}
              onChange={(value) => {
                setChannel(value);
                markDirty();
              }}
              hint="Los canales con «Web» lo muestran en el blog de tu sitio."
            />
            <SelectField
              label="Categoría"
              name="category_id"
              options={categories}
              value={category}
              placeholder="Sin categoría"
              clearable
              testId="blog-category-select"
              onChange={(value) => {
                setCategory(value);
                markDirty();
              }}
              hint={categories.length === 0 ? "Crea categorías en la pestaña Categorías del blog." : "El visitante filtra el blog por categoría."}
            />
          </AsideCard>
          {post && (
            <AsideCard title="Bitácora">
              <Timeline items={post.log.map((entry, index) => ({ key: `${entry.at}-${index}`, title: entry.message, meta: `${entry.user} · ${formatDateTime(entry.at)}`, note: entry.reason ?? undefined }))} />
            </AsideCard>
          )}
        </>
      )}
    />
  );
}
