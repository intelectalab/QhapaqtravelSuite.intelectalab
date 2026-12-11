"use client";

import { Ban, CheckCircle2, Clock, ExternalLink, Eye, FilePen, Mail, MailCheck, MailX, MegaphoneOff, MessageSquareReply, MessagesSquare, MousePointerClick, Pause, Play, Plus, Send, ShieldAlert, Trash2 } from "lucide-react";
import Link from "next/link";
import { useState, type ReactNode } from "react";
import { changePopupStatus, createPopup, deleteComment, deletePopup, moderateComment, replyComment, updatePopup } from "@/app/plataforma/(consola)/marketing-vitrina/landing-actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column, FilterConfig, MetricFilter, SortOption } from "@/components/table/types";
import { Avatar } from "@/components/ui/Avatar";
import { Badge } from "@/components/ui/Badge";
import { ChipToggleGroup } from "@/components/ui/ChipToggleGroup";
import { SelectField } from "@/components/ui/SelectField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { formatDateTime, formatNumber } from "@/lib/format";
import { type CommentsOverview, type ConsoleComment, type ConsolePopup, type PopupsOverview, type Subscriber, type SubscribersOverview } from "@/lib/landing-content";
import type { Tone } from "@/lib/tone";
import { ConsoleAction } from "./ConsoleAction";

const COMMENT_TONE: Record<ConsoleComment["status"], Tone> = { pendiente: "warn", aprobado: "ok", rechazado: "mute", spam: "bad" };

const POPUP_TONE: Record<ConsolePopup["status"], Tone> = { borrador: "mute", activo: "ok", pausado: "warn" };

const SUBSCRIBER_TONE: Record<Subscriber["status"], Tone> = { pendiente: "warn", confirmado: "ok", baja: "mute" };

const percent = (value: number | null) => (value === null ? "—" : `${value.toLocaleString("es-PE", { maximumFractionDigits: 1 })} %`);

function StatusChoice({ name, options, label }: { name: string; options: { value: string; label: string }[]; label: string }) {
  const [value, setValue] = useState(options[0]?.value ?? "");
  return <SelectField label={label} name={name} options={options} value={value} onChange={setValue} />;
}

function CommentActions({ comment }: { comment: ConsoleComment }) {
  return (
    <RowActions>
      <RowIcon tone="view" label="Ver en el artículo" icon={<ExternalLink size={15} />} href={comment.post.href} />
      {comment.actions.length > 0 ? (
        <ConsoleAction id={`moderar-${comment.code}`} label="Moderar" icon={<ShieldAlert size={15} />} rowTone="edit" title={`Moderar ${comment.code}`} description={`${comment.name} · ${comment.post.title}`} submitLabel="Aplicar" action={moderateComment} fields={{ id: comment.id }}>
          <p className="whitespace-pre-line rounded-xl bg-surface-2 p-3.5 text-[13.5px] leading-relaxed text-fg-2">{comment.body}</p>
          <StatusChoice label="Acción" name="status" options={comment.actions} />
        </ConsoleAction>
      ) : null}
      {comment.can_reply && (
        <ConsoleAction id={`responder-${comment.code}`} label="Responder" icon={<MessageSquareReply size={15} />} rowTone="neutral" title={`Responder a ${comment.name}`} description={comment.status === "pendiente" ? "Al responder, el comentario también se aprueba." : "La respuesta se publica con la marca «Equipo KipuControl»."} submitLabel="Publicar respuesta" action={replyComment} fields={{ id: comment.id }}>
          <p className="whitespace-pre-line rounded-xl bg-surface-2 p-3.5 text-[13.5px] leading-relaxed text-fg-2">{comment.body}</p>
          <TextArea label="Respuesta" name="body" rows={5} required minLength={10} maxLength={1500} />
        </ConsoleAction>
      )}
      {(comment.staff || comment.status !== "aprobado") && (
        <ConsoleAction id={`eliminar-${comment.code}`} label="Eliminar" icon={<Trash2 size={15} />} rowTone="delete" title={`Eliminar ${comment.code}`} description="El comentario se borra de forma definitiva. La moderación queda en la auditoría." submitLabel="Eliminar" action={deleteComment} fields={{ id: comment.id }} />
      )}
    </RowActions>
  );
}

const commentColumns: Column<ConsoleComment>[] = [
  {
    id: "comment",
    header: "Comentario",
    mobile: "title",
    cell: (row) => (
      <div className="flex max-w-[460px] gap-3">
        <Avatar name={row.name} />
        <div className="min-w-0">
          <b className="flex flex-wrap items-center gap-1.5 text-[13.5px]">
            {row.name}
            {row.staff && <Badge tone="t1">Equipo</Badge>}
            {row.reply_to && <span className="text-[11.5px] font-normal text-fg-3">responde a {row.reply_to.name}</span>}
          </b>
          <p className="mt-0.5 line-clamp-2 whitespace-normal text-[12.5px] text-fg-2">{row.body}</p>
          {row.email && <small className="block truncate text-[11.5px] text-fg-3">{row.email}</small>}
        </div>
      </div>
    ),
  },
  { id: "post", header: "Artículo", wideOnly: true, cell: (row) => <Link href={row.post.href} target="_blank" className="line-clamp-2 max-w-[220px] whitespace-normal text-[12.5px] text-fg-2 hover:text-accent">{row.post.title}</Link> },
  { id: "created", header: "Fecha", cell: (row) => <span className="whitespace-nowrap text-[12.5px] text-fg-2">{formatDateTime(row.created_at)}</span> },
  { id: "useful", header: "Útil", align: "right", wideOnly: true, cell: (row) => <span className="font-mono text-[13px]">{row.useful}</span> },
  { id: "status", header: "Estado", mobile: "detail", cell: (row) => <span className="flex flex-col gap-0.5"><Badge tone={COMMENT_TONE[row.status]}>{row.status_label}</Badge>{row.moderator && <small className="text-[11px] text-fg-3">{row.moderator}</small>}</span> },
  { id: "actions", header: "", cell: (row) => <CommentActions comment={row} /> },
];

export function CommentsTable({ overview, toolbarEnd }: { overview: CommentsOverview; toolbarEnd?: ReactNode }) {
  const metrics: MetricFilter<ConsoleComment>[] = [
    { id: "pending", label: "Por revisar", tone: overview.counts.pendiente > 0 ? "warn" : "ok", icon: <Clock size={19} />, info: <p>Comentarios en estado pendiente: el primero de cada correo entra así y espera moderación (LND-11).</p>, matches: (row) => row.status === "pendiente" },
    { id: "approved", label: "Publicados", tone: "ok", icon: <CheckCircle2 size={19} />, info: <p>Comentarios aprobados que se ven en el artículo. Un correo con un comentario aprobado publica los siguientes sin moderación.</p>, matches: (row) => row.status === "aprobado" },
    { id: "spam", label: "Spam", tone: "bad", icon: <Ban size={19} />, info: <p>Comentarios con 2 enlaces o más o marcados a mano como spam. El campo trampa descarta a los bots sin guardarlos.</p>, matches: (row) => row.status === "spam" },
    { id: "staff", label: "Respuestas del equipo", tone: "t1", icon: <MessagesSquare size={19} />, info: <p>Respuestas publicadas desde aquí con la marca «Equipo KipuControl». Tienen un solo nivel (LND-12).</p>, matches: (row) => row.staff },
  ];
  const filters: FilterConfig<ConsoleComment>[] = [{ id: "estado", label: "Estado", options: overview.statuses, value: (row) => row.status }];
  const sorts: SortOption<ConsoleComment>[] = [{ id: "created", label: "Fecha", type: "date", value: (row) => row.created_at }, { id: "useful", label: "Votos útiles", type: "number", value: (row) => row.useful }];
  return <DataTable screen="plataforma-landing-comentarios" rows={overview.items} columns={commentColumns} getKey={(row) => row.id} entityLabel="comentarios" searchText={(row) => `${row.code} ${row.name} ${row.email ?? ""} ${row.body} ${row.post.title}`} searchPlaceholder="Buscar persona, texto o artículo" metrics={metrics} filters={filters} sorts={sorts} toolbarEnd={toolbarEnd} emptyTitle="Aún no hay comentarios en el blog" />;
}

function PopupFields({ options, popup }: { options: PopupsOverview["options"]; popup?: ConsolePopup }) {
  const [trigger, setTrigger] = useState(popup?.trigger ?? "salida");
  const [kind, setKind] = useState(popup?.kind ?? "prueba");
  return (
    <>
      <TextField label="Nombre interno" name="name" required maxLength={80} defaultValue={popup?.name} hint="Solo lo ve el equipo." />
      <div className="grid gap-4 sm:grid-cols-2">
        <SelectField label="Cuándo aparece" name="trigger" options={options.triggers} value={trigger} onChange={(value) => setTrigger(value as ConsolePopup["trigger"])} hint={trigger === "salida" ? "Solo en computadora: en móvil no se muestra." : undefined} />
        <SelectField label="Qué ofrece" name="kind" options={options.kinds} value={kind} onChange={(value) => setKind(value as ConsolePopup["kind"])} />
      </div>
      <ChipToggleGroup label="Páginas" name="pages" options={options.pages} defaultValue={popup?.pages ?? ["inicio"]} hint="Nunca aparece en el alta, la bienvenida ni el boletín." />
      <TextField label="Frecuencia en días" name="freq_days" type="number" min={1} max={90} required defaultValue={String(popup?.freq_days ?? 7)} hint="Cada visitante lo ve como máximo una vez en ese plazo." />
      <TextField label="Etiqueta" name="eyebrow" maxLength={40} defaultValue={popup?.eyebrow ?? ""} hint="Opcional, sobre el título." />
      <TextField label="Título" name="title" required maxLength={90} defaultValue={popup?.title} />
      <TextArea label="Texto" name="body" rows={3} required maxLength={280} defaultValue={popup?.body} />
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField label="Texto del botón" name="cta_label" required maxLength={40} defaultValue={popup?.cta_label} />
        <TextField label="Lleva a" name="cta_href" maxLength={200} defaultValue={popup?.cta_href ?? ""} required={kind === "enlace"} hint={kind === "boletin" ? "No hace falta: suscribe al boletín." : "Ruta del sitio, por ejemplo /software/planes."} />
      </div>
    </>
  );
}

function PopupActions({ popup, options }: { popup: ConsolePopup; options: PopupsOverview["options"] }) {
  return (
    <RowActions>
      <ConsoleAction id={`popup-editar-${popup.code}`} label="Editar" icon={<FilePen size={15} />} rowTone="edit" title={`Editar ${popup.code}`} description={popup.name} submitLabel="Guardar" action={updatePopup} fields={{ code: popup.code }}>
        <PopupFields options={options} popup={popup} />
      </ConsoleAction>
      {popup.next.map((next) => (
        <ConsoleAction key={next.value} id={`popup-${next.value}-${popup.code}`} label={next.label} icon={next.value === "activo" ? <Play size={15} /> : <Pause size={15} />} rowTone="neutral" title={`${next.label} ${popup.code}`} description={next.value === "activo" ? "Empieza a mostrarse en las páginas elegidas, una vez por visita." : "Deja de mostrarse; conserva sus vistas y conversiones."} submitLabel={next.label} action={changePopupStatus} fields={{ code: popup.code, status: next.value }} />
      ))}
      {popup.status === "activo" ? (
        <RowIcon tone="delete" label="Eliminar" disabledHint="Pausa el popup antes de eliminarlo" />
      ) : (
        <ConsoleAction id={`popup-eliminar-${popup.code}`} label="Eliminar" icon={<Trash2 size={15} />} rowTone="delete" title={`Eliminar ${popup.code}`} description="Se borra con sus vistas y conversiones. Queda en la auditoría." submitLabel="Eliminar" action={deletePopup} fields={{ code: popup.code }} />
      )}
    </RowActions>
  );
}

export function PopupsTable({ overview }: { overview: PopupsOverview }) {
  const columns: Column<ConsolePopup>[] = [
    { id: "popup", header: "Popup", mobile: "title", cell: (row) => <span className="flex flex-col"><b className="text-[13.5px]">{row.name}</b><small className="text-[12px] text-fg-3">{row.code} · {row.kind_label}</small></span> },
    { id: "trigger", header: "Cuándo", cell: (row) => <span className="text-[13px]">{row.trigger_label}<small className="block text-[12px] text-fg-3">1 vez cada {row.freq_days} días</small></span> },
    { id: "pages", header: "Páginas", wideOnly: true, cell: (row) => <span className="text-[12.5px] text-fg-2">{row.page_labels.join(", ")}</span> },
    { id: "views", header: "Vistas", align: "right", cell: (row) => <span className="font-mono text-[13px]">{formatNumber(row.views)}</span> },
    { id: "conversion", header: "Conversión", align: "right", cell: (row) => <span className="font-mono text-[13px]">{percent(row.conversion_pct)}<small className="block text-[11.5px] text-fg-3">{formatNumber(row.conversions)}</small></span> },
    { id: "status", header: "Estado", mobile: "detail", cell: (row) => <Badge tone={POPUP_TONE[row.status]}>{row.status_label}</Badge> },
    { id: "actions", header: "", cell: (row) => <PopupActions popup={row} options={overview.options} /> },
  ];
  const rate = overview.counts.views > 0 ? (overview.counts.conversions / overview.counts.views) * 100 : null;
  const metrics: MetricFilter<ConsolePopup>[] = [
    { id: "active", label: "Activos", tone: "ok", icon: <Play size={19} />, info: <p>Popups que se muestran hoy. Cada visita ve uno como máximo y nunca en el alta ni a quien ya tiene sesión (LND-13).</p>, matches: (row) => row.status === "activo" },
    { id: "paused", label: "Pausados o en borrador", tone: "mute", icon: <MegaphoneOff size={19} />, info: <p>Popups que no se muestran. Los borradores aún no se activaron nunca.</p>, matches: (row) => row.status !== "activo" },
    { id: "views", label: "Vistas", tone: "t1", icon: <Eye size={19} />, display: formatNumber(overview.counts.views), note: `${formatNumber(overview.counts.conversions)} conversiones · ${percent(rate)}`, info: <p>Suma de las veces que se mostró cada popup y de las conversiones: correo enviado, suscripción al boletín o clic en el botón.</p>, matches: (row) => row.views > 0 },
  ];
  return (
    <div className="flex flex-col gap-4">
      <div className="flex justify-end">
        <ConsoleAction id="popup-nuevo" label="Nuevo popup" icon={<Plus size={16} />} variant="primary" title="Nuevo popup" description="Se crea en borrador; actívalo cuando esté listo." submitLabel="Crear" action={createPopup}>
          <PopupFields options={overview.options} />
        </ConsoleAction>
      </div>
      <DataTable screen="plataforma-landing-popups" rows={overview.items} columns={columns} getKey={(row) => row.code} entityLabel="popups" searchText={(row) => `${row.code} ${row.name} ${row.title}`} searchPlaceholder="Buscar popup" metrics={metrics} filters={[{ id: "estado", label: "Estado", options: overview.options.statuses, value: (row) => row.status }]} sorts={[{ id: "views", label: "Vistas", type: "number", value: (row) => row.views }]} emptyTitle="Aún no hay popups" />
    </div>
  );
}

export function SubscribersTable({ overview, toolbarEnd }: { overview: SubscribersOverview; toolbarEnd?: ReactNode }) {
  const columns: Column<Subscriber>[] = [
    { id: "email", header: "Correo", mobile: "title", cell: (row) => <span className="flex items-center gap-2 text-[13.5px]"><Mail size={15} className="text-fg-3" />{row.email}</span> },
    { id: "source", header: "Se suscribió desde", cell: (row) => <span className="text-[13px] text-fg-2">{row.source_label}</span> },
    { id: "created", header: "Fecha", cell: (row) => <span className="whitespace-nowrap text-[12.5px] text-fg-2">{formatDateTime(row.created_at)}</span> },
    { id: "confirmed", header: "Confirmó", wideOnly: true, cell: (row) => <span className="whitespace-nowrap text-[12.5px] text-fg-2">{row.confirmed_at ? formatDateTime(row.confirmed_at) : "—"}</span> },
    { id: "status", header: "Estado", mobile: "detail", cell: (row) => <Badge tone={SUBSCRIBER_TONE[row.status]}>{row.status_label}</Badge> },
  ];
  const best = [...overview.sources].sort((a, b) => b.confirmed - a.confirmed)[0];
  const metrics: MetricFilter<Subscriber>[] = [
    { id: "confirmed", label: "Confirmados", tone: "ok", icon: <MailCheck size={19} />, info: <p>Correos que confirmaron con el enlace del primer mensaje (doble confirmación, LND-14). Solo a ellos se les envía el boletín.</p>, matches: (row) => row.status === "confirmado" },
    { id: "pending", label: "Por confirmar", tone: "warn", icon: <Send size={19} />, info: <p>Recibieron el correo de confirmación y todavía no hacen clic. Si vuelven a suscribirse se reenvía, como mucho cada 10 minutos.</p>, matches: (row) => row.status === "pendiente" },
    { id: "unsubscribed", label: "De baja", tone: "mute", icon: <MailX size={19} />, info: <p>Se dieron de baja con el enlace de un clic que va en cada correo. No se les vuelve a escribir.</p>, matches: (row) => row.status === "baja" },
    { id: "source", label: "Mejor origen", tone: "t1", icon: <MousePointerClick size={19} />, display: best?.label ?? "—", note: best ? `${best.confirmed} ${best.confirmed === 1 ? "confirmado" : "confirmados"}` : undefined, info: <p>Lugar de la página que trajo más suscriptores confirmados: pie, blog, 60 % del artículo o popup al salir.</p>, matches: (row) => row.source === best?.value },
  ];
  return <DataTable screen="plataforma-landing-boletin" rows={overview.items} columns={columns} getKey={(row) => row.id} entityLabel="suscriptores" searchText={(row) => row.email} searchPlaceholder="Buscar correo" metrics={metrics} filters={[{ id: "origen", label: "Origen", options: overview.sources, value: (row) => row.source }]} sorts={[{ id: "created", label: "Fecha", type: "date", value: (row) => row.created_at }]} toolbarEnd={toolbarEnd} emptyTitle="Aún no hay suscriptores" />;
}
