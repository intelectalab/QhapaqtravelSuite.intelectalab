"use client";

import { Archive, ArchiveRestore, FolderPlus, Languages, PenLine, Search, Tags, Trash2 } from "lucide-react";
import { archiveCategory, deleteTranslation, restoreCategory, saveCategory, saveTranslation } from "@/app/(backoffice)/canales/blog/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, MetricFilter } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { ArticleEditor } from "@/components/ui/ArticleEditor";
import type { ArticleImageKit } from "@/lib/article";
import type { CmsCategories, CmsCategory, CmsTranslation, CmsTranslations } from "@/lib/channels";
import { formatDate, formatDateTime, formatNumber } from "@/lib/format";
import type { StepResult } from "@/lib/server/resource";

const initial: StepResult = { message: null, done: false };

function CategoryFields({ category }: { category?: CmsCategory }) {
  return (
    <>
      {category && (
        <>
          <input type="hidden" name="id" value={category.id} />
          <input type="hidden" name="lock_version" value={category.lock_version} />
        </>
      )}
      <TextField label="Nombre" name="name" required minLength={2} maxLength={60} defaultValue={category?.name ?? ""} />
      <TextField label="Nombre en inglés" name="name_en" maxLength={60} defaultValue={category?.name_en ?? ""} hint="Se muestra cuando el visitante elige inglés. Si lo dejas vacío se usa el nombre en español." />
      <TextField label="Dirección" name="slug" maxLength={60} defaultValue={category?.slug ?? ""} icon={<Search size={17} />} hint="Se arma del nombre si la dejas vacía. Es el filtro ?categoria= del blog." />
      <TextArea label="Descripción" name="description" maxLength={200} rows={3} defaultValue={category?.description ?? ""} />
      <TextField label="Orden" name="sort_order" type="number" min={0} max={999} defaultValue={String(category?.sort_order ?? 0)} hint="Las categorías con número menor aparecen primero." />
    </>
  );
}

export function CategoryFormAction({ category }: { category?: CmsCategory }) {
  return (
    <PanelAction<StepResult>
      label={category ? "Editar" : "Nueva categoría"}
      icon={category ? undefined : <FolderPlus size={16} />}
      variant={category ? "secondary" : "primary"}
      formId={category ? `blog-categoria-${category.id}` : "blog-categoria-nueva"}
      title={category ? "Editar categoría" : "Nueva categoría"}
      description="Agrupa los artículos del blog. El visitante las ve como filtros en la lista del blog."
      submitLabel={category ? "Guardar" : "Crear categoría"}
      action={saveCategory}
      initial={initial}
      successToast={category ? "Categoría guardada." : "Categoría creada."}
      testId={category ? `blog-category-edit:${category.slug}` : "blog-category-new"}
      trigger={category ? (open) => <RowIcon tone="edit" label="Editar" onClick={open} /> : undefined}
    >
      {() => <CategoryFields category={category} />}
    </PanelAction>
  );
}

function CategoryStateAction({ category }: { category: CmsCategory }) {
  const restoring = category.archived;
  return (
    <PanelAction<StepResult>
      label={restoring ? "Restaurar" : "Archivar"}
      formId={`blog-categoria-${restoring ? "restaurar" : "archivar"}-${category.id}`}
      title={restoring ? "Restaurar categoría" : "Archivar categoría"}
      description={restoring ? `${category.name} vuelve a estar disponible en el editor y en el blog.` : `${category.name} deja de mostrarse como filtro y no se puede elegir en artículos nuevos. Los ${category.articles} artículos que la usan la conservan.`}
      submitLabel={restoring ? "Restaurar" : "Archivar"}
      action={restoring ? restoreCategory : archiveCategory}
      initial={initial}
      successToast={restoring ? "Categoría restaurada." : "Categoría archivada."}
      trigger={(open) => <RowIcon tone={restoring ? "neutral" : "delete"} label={restoring ? "Restaurar" : "Archivar"} icon={restoring ? <ArchiveRestore size={15} /> : <Archive size={15} />} onClick={open} testId={`blog-category-${restoring ? "restore" : "archive"}:${category.slug}`} />}
    >
      {() => <input type="hidden" name="id" value={category.id} />}
    </PanelAction>
  );
}

export function BlogCategoriesTable({ data, canEdit }: { data: CmsCategories; canEdit: boolean }) {
  const columns: Column<CmsCategory>[] = [
    {
      id: "name",
      header: "Categoría",
      mobile: "title",
      cell: (row) => (
        <span className="flex max-w-[380px] flex-col whitespace-normal">
          <b className="text-[13.5px] font-semibold leading-snug text-fg">{row.name}</b>
          <small className="text-[12px] text-fg-3">{row.name_en ? `${row.name_en} · ` : ""}?categoria={row.slug}</small>
        </span>
      ),
    },
    { id: "articles", header: "Artículos", align: "right", cell: (row) => <span className="font-mono text-[13px]">{formatNumber(row.articles)}</span> },
    { id: "published", header: "Publicados", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px]">{formatNumber(row.published)}</span> },
    { id: "order", header: "Orden", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px]">{row.sort_order}</span> },
    { id: "updated", header: "Actualizada", wideOnly: true, cell: (row) => <span className="whitespace-nowrap text-[12.5px] text-fg-2">{formatDate(row.updated_at)}</span> },
    { id: "status", header: "Estado", mobile: "detail", cell: (row) => <Badge tone={row.archived ? "mute" : "ok"}>{row.archived ? "Archivada" : "Activa"}</Badge> },
    {
      id: "actions",
      header: "",
      cell: (row) =>
        canEdit ? (
          <RowActions>
            {!row.archived && <CategoryFormAction category={row} />}
            <CategoryStateAction category={row} />
          </RowActions>
        ) : null,
    },
  ];
  const metrics: MetricFilter<CmsCategory>[] = [
    { id: "activas", label: "Activas", tone: "ok", icon: <Tags size={19} />, info: <p>Categorías que se ven como filtros en el blog y se pueden elegir en el editor.</p>, matches: (row) => !row.archived },
    { id: "archivadas", label: "Archivadas", tone: "mute", icon: <Archive size={19} />, info: <p>Categorías retiradas. Los artículos que las usaban las conservan hasta que elijas otra.</p>, matches: (row) => row.archived },
  ];
  return (
    <DataTable
      screen="canales-blog-categorias"
      rows={data.items}
      columns={columns}
      getKey={(row) => row.id}
      entityLabel="categorías"
      searchText={(row) => `${row.name} ${row.name_en ?? ""} ${row.slug}`}
      searchPlaceholder="Buscar categoría"
      metrics={metrics}
      sorts={[{ id: "order", label: "Orden", value: (row) => String(row.sort_order).padStart(3, "0") }, { id: "name", label: "Nombre", value: (row) => row.name }]}
      toolbarEnd={canEdit ? <CategoryFormAction /> : undefined}
      emptyTitle="Aún no hay categorías"
    />
  );
}

function TranslationFields({ item, code, images }: { item: CmsTranslation; code: string; images: ArticleImageKit }) {
  return (
    <>
      <input type="hidden" name="code" value={code} />
      <input type="hidden" name="locale" value={item.locale} />
      <TextField label="Título" name="title" required minLength={3} maxLength={200} defaultValue={item.title ?? ""} />
      <TextField label="Título SEO" name="seo_title" maxLength={60} defaultValue={item.seo_title ?? ""} hint="Si lo dejas vacío se usa el título traducido." />
      <TextArea label="Resumen" name="seo_description" maxLength={160} rows={3} defaultValue={item.seo_description ?? ""} hint="Se ve en la lista del blog y en los buscadores." />
      <ArticleEditor name="body" label="Texto" defaultValue={item.body ?? ""} images={images} placeholder="Escribe la traducción con el mismo formato del artículo." hint="Si lo dejas vacío se muestra el texto en español." />
    </>
  );
}

export function PostTranslationsCard({ data, images, canEdit }: { data: CmsTranslations; images: ArticleImageKit; canEdit: boolean }) {
  return (
    <Card className="lift mt-6">
      <TintCardTitle
        icon={Languages}
        title="Idiomas del artículo"
        aside={<InfoTip>El español es el idioma principal. La traducción se publica con el artículo en la misma dirección con ?lang=en, y los buscadores la reciben en hreflang y en el mapa del sitio. Solo se anuncian los idiomas traducidos.</InfoTip>}
      />
      <ul className="mt-2 grid gap-2">
        <li className="flex flex-wrap items-center gap-3 rounded-[14px] border border-line px-4 py-3">
          <span className="min-w-0 flex-1">
            <b className="block text-[14px] text-fg">Español</b>
            <span className="text-[12.5px] text-fg-3">{formatNumber(data.source.words)} palabras · idioma principal</span>
          </span>
          <Badge tone="t1">es</Badge>
        </li>
        {data.items.map((item) => (
          <li key={item.locale} data-testid={`blog-translation:${item.locale}`} className="flex flex-wrap items-center gap-3 rounded-[14px] border border-line px-4 py-3">
            <span className="min-w-0 flex-1">
              <b className="block text-[14px] text-fg">{item.label}</b>
              <span className="text-[12.5px] text-fg-3">{item.translated ? `${formatNumber(item.words)} palabras${item.updated_at ? ` · ${formatDateTime(item.updated_at)}` : ""}` : "Sin traducir: no se anuncia a los buscadores"}</span>
            </span>
            <Badge tone={item.translated ? "ok" : "mute"}>{item.translated ? item.hreflang : "Pendiente"}</Badge>
            {canEdit && (
              <PanelAction<StepResult>
                label={item.translated ? "Editar" : "Traducir"}
                icon={<PenLine size={14} />}
                variant="ghost"
                size="sm"
                formId={`blog-traducir-${item.locale}-${data.source.code}`}
                title={`Traducción al ${item.label.toLowerCase()}`}
                description={`Del artículo «${data.source.title}». Se guarda aparte: el texto en español no cambia.`}
                submitLabel="Guardar traducción"
                action={saveTranslation}
                initial={initial}
                successToast="Traducción guardada."
                testId={`blog-translation-edit:${item.locale}`}
              >
                {() => <TranslationFields item={item} code={data.source.code} images={images} />}
              </PanelAction>
            )}
            {canEdit && item.translated && (
              <PanelAction<StepResult>
                label="Quitar"
                icon={<Trash2 size={14} />}
                variant="ghost"
                size="sm"
                formId={`blog-quitar-${item.locale}-${data.source.code}`}
                title={`Quitar la traducción al ${item.label.toLowerCase()}`}
                description="Deja de anunciarse a los buscadores y la dirección con ?lang muestra el artículo en español. El cambio queda en la auditoría."
                submitLabel="Quitar"
                action={deleteTranslation}
                initial={initial}
                successToast="Traducción quitada."
              >
                {() => (
                  <>
                    <input type="hidden" name="code" value={data.source.code} />
                    <input type="hidden" name="locale" value={item.locale} />
                  </>
                )}
              </PanelAction>
            )}
          </li>
        ))}
      </ul>
    </Card>
  );
}
