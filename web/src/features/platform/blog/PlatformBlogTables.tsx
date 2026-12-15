"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { BookOpenText, ExternalLink, Eye, FilePen, MapPin, Plus } from "lucide-react";
import Link from "next/link";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, MetricFilter } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { formatDateTime, formatNumber } from "@/lib/format";
import type { ConsolePost, PostsOverview } from "@/lib/landing-content";
import { editorHref } from "@/lib/platform-blog";
import { type BlogPost, cityLabel, type PostsOverview as ShowcasePostsOverview } from "@/lib/vitrina";
import { DeleteAction, POST_STATUS, publishBlocker, showcaseNext, StatusActions } from "./PlatformPostEditor";

const NewButton = ({ href }: { href: string }) => (
  <Button href={href} variant="primary" icon={<Plus size={16} />} iconOnlyOnMobile>
    Nuevo artículo
  </Button>
);

const status = (value: string) => {
  const meta = POST_STATUS[value] ?? POST_STATUS.borrador;
  return <Badge tone={meta.tone}>{meta.label}</Badge>;
};

const Title = ({ href, title, detail }: { href: string; title: string; detail: string }) => (
  <span className="flex max-w-[460px] flex-col whitespace-normal">
    <Link href={href} className="text-[13.5px] font-semibold leading-snug text-fg hover:text-accent">{title}</Link>
    <small className="text-[12px] text-fg-3">{detail}</small>
  </span>
);

const Words = ({ value, min }: { value: number; min: number }) => <span className={value < min ? "font-mono text-[13px] text-warn" : "font-mono text-[13px]"}>{formatNumber(value)}</span>;

export function KipuPostsTable({ overview }: { overview: PostsOverview }) {
  const product = useProduct();
  const min = overview.rules.min_words;
  const columns: Column<ConsolePost>[] = [
    { id: "post", header: "Artículo", mobile: "title", cell: (row) => <Title href={editorHref("kipucontrol", row.id)} title={row.title} detail={`${row.category_label ?? "Sin categoría"} · ${row.author_name ?? `Equipo ${product.name}`}${row.featured ? " · destacado" : ""}`} /> },
    { id: "words", header: "Palabras", align: "right", wideOnly: true, cell: (row) => <Words value={row.word_count} min={min} /> },
    { id: "reads", header: "Lecturas", align: "right", cell: (row) => <span className="font-mono text-[13px]">{formatNumber(row.reads)}</span> },
    { id: "comments", header: "Comentarios", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px]">{row.comments.approved}{row.comments.pending > 0 && <small className="block text-[11.5px] text-warn">{row.comments.pending} por revisar</small>}</span> },
    { id: "published", header: "Publicado", wideOnly: true, cell: (row) => <span className="whitespace-nowrap text-[12.5px] text-fg-2">{row.published_at ? formatDateTime(row.published_at) : "—"}</span> },
    { id: "status", header: "Estado", mobile: "detail", cell: (row) => status(row.status) },
    {
      id: "actions",
      header: "",
      cell: (row) => (
        <RowActions>
          <RowIcon tone="view" label="Ver artículo" href={editorHref("kipucontrol", row.id)} />
          <RowIcon tone="neutral" label="Ver en el blog" icon={<ExternalLink size={15} />} href={row.status === "publicado" ? row.href : undefined} disabledHint={row.status === "publicado" ? undefined : "Todavía no está publicado"} opensRow={false} />
          <StatusActions site="kipucontrol" id={row.id} title={row.title} next={row.next} minWords={min} blocked={publishBlocker({ words: row.word_count, minWords: min })} rowTone />
          {row.deletable ? <DeleteAction site="kipucontrol" id={row.id} title={row.title} deletable rowTone /> : <RowIcon tone="delete" label="Eliminar" disabledHint="Ya se publicó: archívalo para retirarlo" />}
        </RowActions>
      ),
    },
  ];
  const metrics: MetricFilter<ConsolePost>[] = [
    { id: "published", label: "Publicados", icon: <BookOpenText size={19} />, info: <p>Artículos visibles en /software/blog. También salen en el sitemap y en /llms.txt.</p>, matches: (row) => row.status === "publicado" },
    { id: "drafts", label: "Borradores", icon: <FilePen size={19} />, info: <p>Artículos en preparación. Para publicarlos necesitan categoría y al menos {min} palabras.</p>, matches: (row) => row.status === "borrador" },
    { id: "reads", label: "Lecturas", icon: <Eye size={19} />, display: formatNumber(overview.counts.reads), note: "Una por visitante al día", info: <p>Suma de lecturas de todos los artículos. Se cuenta una vez por visitante y día, sin cookies.</p>, matches: (row) => row.reads > 0 },
  ];
  return <DataTable screen="plataforma-blog-kipucontrol" rows={overview.items} columns={columns} getKey={(row) => row.id} entityLabel="artículos" searchText={(row) => `${row.title} ${row.focus_keyword} ${row.author_name ?? ""}`} searchPlaceholder="Buscar artículo o palabra clave" metrics={metrics} filters={[{ id: "categoria", label: "Categoría", options: overview.categories, value: (row) => row.category ?? "" }]} sorts={[{ id: "reads", label: "Lecturas", type: "number", value: (row) => row.reads }, { id: "published", label: "Publicación", type: "date", value: (row) => row.published_at ?? "" }]} toolbarEnd={<NewButton href={editorHref("kipucontrol")} />} emptyTitle="Aún no hay artículos" />;
}

export function ShowcasePostsTable({ overview, publicBase }: { overview: ShowcasePostsOverview; publicBase: string }) {
  const min = overview.rules.min_words;
  const columns: Column<BlogPost>[] = [
    { id: "post", header: "Artículo", mobile: "title", cell: (row) => <Title href={editorHref("rutas-libres", row.id)} title={row.title} detail={`${row.city ? cityLabel(row.city) : "Todo el Perú"} · ${row.focus_keyword}`} /> },
    { id: "words", header: "Palabras", align: "right", wideOnly: true, cell: (row) => <Words value={row.word_count} min={min} /> },
    { id: "tours", header: "Tours", align: "right", wideOnly: true, cell: (row) => <span className={row.linked_listing_ids.length >= overview.rules.min_listings ? "font-mono text-[13px]" : "font-mono text-[13px] text-warn"}>{row.linked_listing_ids.length}</span> },
    { id: "published", header: "Publicado", wideOnly: true, cell: (row) => <span className="whitespace-nowrap text-[12.5px] text-fg-2">{row.published_at ? formatDateTime(row.published_at) : "—"}</span> },
    { id: "status", header: "Estado", mobile: "detail", cell: (row) => status(row.status) },
    {
      id: "actions",
      header: "",
      cell: (row) => (
        <RowActions>
          <RowIcon tone="view" label="Ver artículo" href={editorHref("rutas-libres", row.id)} />
          <RowIcon tone="neutral" label="Ver en el blog" icon={<ExternalLink size={15} />} href={row.status === "publicado" ? `${publicBase}/${row.slug}` : undefined} disabledHint={row.status === "publicado" ? undefined : "Todavía no está publicado"} opensRow={false} />
          <StatusActions site="rutas-libres" id={row.id} title={row.title} next={showcaseNext(row.status)} minWords={min} blocked={publishBlocker({ words: row.word_count, minWords: min, listings: row.linked_listing_ids.length, minListings: overview.rules.min_listings })} rowTone />
        </RowActions>
      ),
    },
  ];
  const metrics: MetricFilter<BlogPost>[] = [
    { id: "published", label: "Publicados", icon: <BookOpenText size={19} />, info: <p>Artículos visibles en el blog de Rutas Libres.</p>, matches: (row) => row.status === "publicado" },
    { id: "drafts", label: "Borradores", icon: <FilePen size={19} />, info: <p>Para publicar necesitan {min} palabras o más, palabra clave y {overview.rules.min_listings} tours enlazados de su ciudad.</p>, matches: (row) => row.status === "borrador" || row.status === "en_revision" },
    { id: "cities", label: "Ciudades", icon: <MapPin size={19} />, display: formatNumber(new Set(overview.items.map((row) => row.city).filter(Boolean)).size), info: <p>Ciudades que ya tienen al menos un artículo. Cada guía enlaza a los tours de su ciudad.</p>, matches: (row) => row.city !== null },
  ];
  return <DataTable screen="plataforma-blog-rutaslibres" rows={overview.items} columns={columns} getKey={(row) => row.id} entityLabel="artículos" searchText={(row) => `${row.title} ${row.focus_keyword} ${row.slug}`} searchPlaceholder="Buscar artículo o palabra clave" metrics={metrics} filters={[{ id: "ciudad", label: "Ciudad", options: Array.from(new Set(overview.items.map((row) => row.city).filter((value): value is string => Boolean(value)))).map((value) => ({ value, label: cityLabel(value) })), value: (row) => row.city ?? "" }]} toolbarEnd={<NewButton href={editorHref("rutas-libres")} />} emptyTitle="Aún no hay artículos" />;
}
