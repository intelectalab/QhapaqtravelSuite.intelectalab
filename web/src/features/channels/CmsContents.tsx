"use client";

import { Archive, CircleCheck, Eye, EyeOff, FilePen, FileText, Globe, Image as ImageIcon, Loader2, Plus, Scale, SendHorizontal } from "lucide-react";
import { useState, useTransition, type ReactNode } from "react";
import { archiveContent, previewContent, saveContent, transitionContent } from "@/app/(backoffice)/canales/cms/actions";
import { BlockedNotice } from "@/components/ui/BlockedNotice";
import { Button } from "@/components/ui/Button";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { FieldList } from "@/components/ui/Details";
import { PanelAction } from "@/components/ui/PanelAction";
import { RichText } from "@/components/ui/RichText";
import { SelectField } from "@/components/ui/SelectField";
import { TextArea } from "@/components/ui/TextArea";
import { DateField } from "@/components/ui/DateField";
import { TextField } from "@/components/ui/TextField";
import { CMS_ACTIONS, CMS_FLOW, channelStatus, type CmsContent, type CmsOverview, type CmsPreview } from "@/lib/channels";
import { formatDate, formatDateTime } from "@/lib/format";
import type { StepResult } from "@/lib/server/resource";
import { ChannelBadge, DetailPanel, PanelSection, Timeline } from "./ChannelUi";

const initial: StepResult = { message: null, done: false };

const TYPE_ICON: Record<string, typeof FileText> = { Página: Globe, Artículo: FileText, Banner: ImageIcon, "Página legal": Scale, Landing: Globe };

const FLOW_CARD: Record<string, { icon: ReactNode; info: string }> = {
  borrador: { icon: <FilePen size={19} />, info: "Contenidos en preparación que todavía no se envían a revisión." },
  en_revision: { icon: <SendHorizontal size={19} />, info: "Contenidos enviados a revisión que esperan a un editor." },
  aprobado: { icon: <CircleCheck size={19} />, info: "Contenidos aprobados listos para publicar; para publicar hace falta el título SEO." },
  publicado: { icon: <Globe size={19} />, info: "Contenidos publicados: son los únicos que llegan al sitio web y los portales." },
  despublicado: { icon: <EyeOff size={19} />, info: "Contenidos retirados de los canales; el motivo queda en la bitácora." },
};

function EditorPreview({ code, formId }: { code?: string; formId: string }) {
  const [pending, start] = useTransition();
  const [body, setBody] = useState<string | null>(null);
  const [preview, setPreview] = useState<CmsPreview | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const run = () => {
    const form = document.getElementById(formId);
    if (!(form instanceof HTMLFormElement)) return;
    const values = Object.fromEntries([...new FormData(form).entries()].map(([key, value]) => [key, typeof value === "string" ? value : ""]));
    setBody(values.body ?? "");
    setMessage(null);
    if (!code) {
      setPreview(null);
      return;
    }
    start(async () => {
      const result = await previewContent(code, values);
      setPreview(result.data);
      setMessage(result.message);
    });
  };
  return (
    <PanelSection title="Vista previa" aside={<Button size="sm" variant="ghost" icon={pending ? <Loader2 size={14} className="animate-spin" /> : <Eye size={14} />} onClick={run} disabled={pending}>{body === null ? "Ver cómo queda" : "Actualizar"}</Button>}>
      {body === null ? (
        <p className="text-[12.5px] text-fg-3">Revisa el texto y cómo aparecerá en los buscadores antes de guardar. No cambia nada.</p>
      ) : (
        <div className="flex flex-col gap-3">
          {preview && (
            <div className="lift rounded-tile border border-line bg-surface px-3.5 py-3">
              <span className="block truncate text-[12px] text-ok">{preview.serp.url}</span>
              <b className="mt-0.5 block text-[15px] font-semibold leading-snug text-accent">{preview.serp.title || "Sin título"}</b>
              <span className="mt-0.5 line-clamp-2 block text-[12.5px] text-fg-2">{preview.serp.description}</span>
              <span className="mt-2 block text-[11.5px] text-fg-3">Título {preview.serp.title_length}/60 · descripción {preview.serp.description_length}/160 · {preview.words} palabras</span>
              {preview.serp.warnings.map((warning) => (
                <span key={warning} className="mt-1 block text-[12px] font-medium text-warn">{warning}</span>
              ))}
            </div>
          )}
          {!code && <p className="text-[12px] text-fg-3">La vista en buscadores aparece una vez guardado el borrador.</p>}
          {message && <p className="text-[12.5px] text-bad">{message}</p>}
          {body.trim() ? <Markdown body={body} /> : <p className="text-[12.5px] text-fg-3">Escribe el contenido para verlo aquí.</p>}
        </div>
      )}
    </PanelSection>
  );
}

export function ContentFormAction({ content, overview, iconOnly = false }: { content?: CmsContent; overview: Pick<CmsOverview, "types" | "channels">; iconOnly?: boolean }) {
  return (
    <PanelAction<StepResult>
      label={content ? "Editar" : "Nuevo contenido"}
      icon={<Plus size={16} strokeWidth={2.4} />}
      variant="primary"
      formId={content ? `cms-${content.code}` : "cms-new"}
      title={content ? "Editar contenido" : "Nuevo contenido"}
      description={content ? `${content.code} · ${channelStatus(content.status).label}${content.status === "publicado" ? ". Los cambios se ven de inmediato." : ""}` : "Se guarda como borrador. Luego lo envías a revisión."}
      submitLabel={content ? "Guardar cambios" : "Crear borrador"}
      action={saveContent}
      initial={initial}
      trigger={iconOnly ? (open) => <RowIcon tone="edit" label="Editar" onClick={open} /> : undefined}
    >
      {() => (
        <>
          {content && <input type="hidden" name="code" value={content.code} />}
          {content && <input type="hidden" name="lock_version" value={content.lock_version} />}
          <TextField label="Título" name="title" required minLength={3} maxLength={200} defaultValue={content?.title} />
          <div className="grid grid-cols-2 gap-3">
            <SelectField label="Tipo" name="type" options={overview.types.map((value) => ({ value, label: value }))} defaultValue={content?.type ?? overview.types[0]} />
            <SelectField label="Canal" name="channel" options={overview.channels.map((value) => ({ value, label: value }))} defaultValue={content?.channel ?? overview.channels[0]} />
          </div>
          <TextField label="URL" name="slug" maxLength={60} defaultValue={content?.slug} hint="Si la dejas vacía, se genera a partir del título." />
          <TextArea label="Contenido" name="body" rows={9} required defaultValue={content?.body} hint="Usa ## para subtítulos y - para listas." />
          <PanelSection title="Buscadores">
            <TextField label="Título SEO" name="seo_title" maxLength={60} defaultValue={content?.seo_title ?? undefined} hint="Obligatorio para publicar. Hasta 60 caracteres." />
            <TextArea label="Descripción SEO" name="seo_description" rows={2} maxLength={160} defaultValue={content?.seo_description ?? undefined} />
          </PanelSection>
          <PanelSection title="Vigencia (banners y landings)">
            <div className="grid grid-cols-2 gap-3">
              <DateField label="Desde" name="valid_from" defaultValue={content?.valid_from} />
              <DateField label="Hasta" name="valid_to" defaultValue={content?.valid_to} />
            </div>
          </PanelSection>
          <EditorPreview code={content?.code} formId={content ? `cms-${content.code}` : "cms-new"} />
        </>
      )}
    </PanelAction>
  );
}

export function TransitionAction({ content, to }: { content: CmsContent; to: string }) {
  const meta = CMS_ACTIONS[to];
  const approval = to === "aprobado" ? content.approval ?? null : null;
  const blocked = to === "publicado" && !content.seo_title ? "Falta el título SEO: complétalo y guarda el artículo antes de publicar." : approval?.blocked ? approval.message : null;
  const notice = blocked ?? approval?.message ?? null;
  return (
    <PanelAction<StepResult>
      label={meta.label}
      formId={`cms-${content.code}-${to}`}
      title={meta.label}
      description={`${content.title}. ${meta.hint}`}
      submitLabel={meta.label}
      action={transitionContent}
      initial={initial}
      submitDisabled={blocked !== null}
      trigger={(open) => (
        <button type="button" onClick={open} className="inline-flex h-8 items-center gap-1.5 rounded-[9px] bg-accent/10 px-2.5 text-[12.5px] font-semibold text-accent transition-transform duration-300 hover:-translate-y-0.5">
          <SendHorizontal size={13} />
          {meta.label}
        </button>
      )}
    >
      {() => (
        <>
          <input type="hidden" name="code" value={content.code} />
          <input type="hidden" name="lock_version" value={content.lock_version} />
          <input type="hidden" name="to" value={to} />
          {meta.reason ? <TextArea label="Motivo" name="reason" rows={3} required maxLength={300} hint="Obligatorio. Queda en la bitácora del artículo." /> : notice ? <BlockedNotice text={notice} /> : <p className="text-[13px] text-fg-2">Confirma para continuar.</p>}
        </>
      )}
    </PanelAction>
  );
}

export function ArchiveAction({ content }: { content: CmsContent }) {
  if (content.status === "publicado") return <RowIcon tone="delete" label="Archivar" icon={<Archive size={15} />} disabledHint="Despublícalo antes de archivarlo" />;
  return (
    <PanelAction<StepResult>
      label="Archivar"
      formId={`cms-archive-${content.code}`}
      title="Archivar contenido"
      description={`${content.title}. Sale de la lista y libera su URL; la bitácora se conserva.`}
      submitLabel="Archivar"
      action={archiveContent}
      initial={initial}
      trigger={(open) => <RowIcon tone="delete" label="Archivar" icon={<Archive size={15} />} onClick={open} />}
    >
      {() => <input type="hidden" name="code" value={content.code} />}
    </PanelAction>
  );
}

function Markdown({ body }: { body: string }) {
  return <RichText body={body} size="sm" className="rounded-tile border border-line bg-surface-2/50 p-4" />;
}

function ContentDetail({ content }: { content: CmsContent }) {
  return (
    <DetailPanel label="Ver contenido" title={content.title} description={`${content.code} · /${content.slug}`}>
      <div className="flex flex-wrap items-center gap-2">
        <ChannelBadge status={content.status} />
        <span className="text-[12.5px] text-fg-3">{content.type} · {content.channel}</span>
      </div>
      <PanelSection title="Vista previa">
        <Markdown body={content.body} />
      </PanelSection>
      <PanelSection title="Ficha">
        <FieldList
          fields={[
            { label: "Autor", value: content.author },
            { label: "Título SEO", value: content.seo_title ?? <span className="text-warn">Falta para publicar</span> },
            { label: "Publicado", value: content.published_at ? formatDateTime(content.published_at) : "—" },
            { label: "Vigencia", value: content.valid_from || content.valid_to ? `${content.valid_from ? formatDate(content.valid_from) : "—"} – ${content.valid_to ? formatDate(content.valid_to) : "—"}` : "Sin límite" },
          ]}
        />
      </PanelSection>
      <PanelSection title="Bitácora" aside={`${content.log.length}`}>
        <Timeline items={content.log.map((entry, index) => ({ key: `${entry.at}-${index}`, title: entry.message, meta: `${entry.user} · ${formatDateTime(entry.at)}` }))} />
      </PanelSection>
    </DetailPanel>
  );
}

export function CmsTable({ overview }: { overview: CmsOverview }) {
  const rows = overview.items;
  const columns: Column<CmsContent>[] = [
    {
      id: "title",
      header: "Contenido",
      mobile: "title",
      cell: (row) => {
        const Icon = TYPE_ICON[row.type] ?? FileText;
        return (
          <span className="flex min-w-0 items-center gap-2.5">
            <span className="grid h-9 w-9 flex-none place-items-center rounded-[10px] bg-accent/10 text-accent">
              <Icon size={16} />
            </span>
            <span className="min-w-0">
              <b className="block truncate text-[13.5px] font-semibold">{row.title}</b>
              <span className="text-[12px] text-fg-3">/{row.slug}</span>
            </span>
          </span>
        );
      },
    },
    { id: "type", header: "Tipo", cell: (row) => <span className="text-[13px]">{row.type}</span> },
    { id: "channel", header: "Canal", wideOnly: true, cell: (row) => <span className="text-[13px] text-fg-2">{row.channel}</span> },
    { id: "updated", header: "Actualizado", wideOnly: true, cell: (row) => <span className="text-[12.5px] text-fg-2">{row.author} · {formatDate(row.updated_at)}</span> },
    { id: "status", header: "Estado", mobile: "detail", cell: (row) => <ChannelBadge status={row.status} /> },
    {
      id: "actions",
      header: "",
      cell: (row) => (
        <RowActions>
          {row.next.filter((to) => overview.can_publish || (overview.can_edit && to === "en_revision")).map((to) => <TransitionAction key={to} content={row} to={to} />)}
          <ContentDetail content={row} />
          {(overview.can_publish || (overview.can_edit && row.status !== "publicado")) && <ContentFormAction content={row} overview={overview} iconOnly />}
          {overview.can_publish && <ArchiveAction content={row} />}
        </RowActions>
      ),
    },
  ];
  const metrics: MetricFilter<CmsContent>[] = CMS_FLOW.map((status) => ({ id: status, label: channelStatus(status).label, icon: FLOW_CARD[status].icon, info: <p>{FLOW_CARD[status].info}</p>, matches: (row: CmsContent) => row.status === status }));
  const filters: FilterConfig<CmsContent>[] = [
    { id: "type", label: "Tipo", options: [...new Set(rows.map((row) => row.type))].sort((a, b) => a.localeCompare(b, "es")).map((value) => ({ value, label: value })), value: (row) => row.type },
    { id: "status", label: "Estado", options: CMS_FLOW.map((value) => ({ value, label: channelStatus(value).label })), value: (row) => row.status },
    { id: "channel", label: "Canal", options: overview.channels.map((value) => ({ value, label: value })), value: (row) => row.channel },
  ];
  const sorts: SortOption<CmsContent>[] = [
    { id: "updated", label: "Actualización", type: "date", value: (row) => row.updated_at },
    { id: "title", label: "Título", value: (row) => row.title },
  ];
  return <DataTable screen="canales-cms" rows={rows} columns={columns} getKey={(row) => row.code} entityLabel="contenidos" searchText={(row) => `${row.title} ${row.slug} ${row.author} ${row.code}`} searchPlaceholder="Buscar título, URL o autor" metrics={metrics} filters={filters} sorts={sorts} emptyTitle="Sin contenidos" />;
}
