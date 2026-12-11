"use client";

import { BellRing, Newspaper, Receipt } from "lucide-react";
import type { ReactNode } from "react";
import { saveCommentNotice, saveNewsletterSettings } from "@/app/plataforma/(consola)/marketing-vitrina/avisos-actions";
import { saveShowcaseBilling } from "@/app/plataforma/(consola)/vitrina/cobro-actions";
import { SelectField } from "@/components/ui/SelectField";
import { TextArea } from "@/components/ui/TextArea";
import { formatDateTime } from "@/lib/format";
import { ConsoleAction } from "./ConsoleAction";

interface Option {
  value: string;
  label: string;
}

export interface CommentNoticeSettings {
  recipients: string;
  minutes: number;
  options: { recipients: Option[]; minutes: Option[] };
  defaults: { recipients: string; minutes: number };
}

export interface NewsletterSettings {
  note: string;
  max_posts: number;
  limit: number;
  note_max: number;
  defaults: { note: string; max_posts: number };
  last: { period: string; sent: number; posts: number; at: string | null } | null;
}

export interface ShowcaseBillingSettings {
  unmarked: string;
  default: string;
  options: Option[];
}

function Explain({ children }: { children: ReactNode }) {
  return <p className="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-fg-2">{children}</p>;
}

export function CommentNoticeAction({ settings }: { settings: CommentNoticeSettings }) {
  return (
    <ConsoleAction id="aviso-comentarios" label="Aviso por correo" icon={<BellRing size={15} />} size="sm" title="Aviso de comentarios por correo" description="Cuando llega un comentario que espera moderación, la consola puede avisar por correo además de la campana." submitLabel="Guardar" action={saveCommentNotice}>
      <SelectField label="Quién recibe el correo" name="recipients" options={settings.options.recipients} defaultValue={settings.recipients} hint="«Quienes moderan el blog» son los Super Admin y el rol Contenidos del blog, como pide la especificación para los moderadores." />
      <SelectField label="Como mucho un correo" name="minutes" options={settings.options.minutes} defaultValue={String(settings.minutes)} hint="Los comentarios que lleguen dentro de ese plazo se suman al mismo aviso." />
      <Explain>Por defecto avisa a quienes moderan el blog, como mucho cada 30 minutos. Cada cambio queda en la auditoría de la consola.</Explain>
    </ConsoleAction>
  );
}

export function NewsletterSettingsAction({ settings }: { settings: NewsletterSettings }) {
  const posts = Array.from({ length: settings.limit }, (_, index) => ({ value: String(index + 1), label: index === 0 ? "1 artículo" : `${index + 1} artículos` }));
  return (
    <ConsoleAction id="ajustes-boletin" label="Próximo boletín" icon={<Newspaper size={15} />} size="sm" title="Próximo boletín mensual" description="Sale el primer día de cada mes con los artículos del blog de KipuControl del mes anterior." submitLabel="Guardar" action={saveNewsletterSettings}>
      <TextArea label="Nota del mes" name="note" rows={5} maxLength={settings.note_max} defaultValue={settings.note} hint={`Opcional, hasta ${settings.note_max} caracteres. Va al inicio del próximo boletín, por ejemplo con novedades del producto, y se borra al enviarse.`} />
      <SelectField label="Artículos por boletín" name="max_posts" options={posts} defaultValue={String(settings.max_posts)} hint="Los más recientes del mes anterior." />
      <Explain>
        Sin artículos ni nota, ese mes no sale boletín. Con nota y sin artículos, sale solo la nota.
        {settings.last ? ` El último salió el ${settings.last.at ? formatDateTime(settings.last.at) : settings.last.period} a ${settings.last.sent} ${settings.last.sent === 1 ? "suscriptor" : "suscriptores"}.` : ""}
      </Explain>
    </ConsoleAction>
  );
}

export function ShowcaseBillingAction({ settings }: { settings: ShowcaseBillingSettings }) {
  return (
    <ConsoleAction id="cobro-vitrina" label="Cobro" icon={<Receipt size={15} />} size="sm" title="Cobro de la vitrina" description="Al cierre de cada mes se facturan los cargos por asistente después del cupo gratis y las comisiones de tours de pago." submitLabel="Guardar" action={saveShowcaseBilling}>
      <SelectField label="Reservas por asistente sin marcar al cierre" name="unmarked" options={settings.options} defaultValue={settings.unmarked} hint="Las que la agencia no marcó como «Asistió» ni «No se presentó» antes de facturar. Las comisiones de tours de pago se cobran siempre." />
      <Explain>Por defecto se cobran igual, como hasta ahora. Con «Esperan», quedan fuera de la factura hasta que la agencia marque la asistencia y entran en la del mes siguiente. Cada cambio queda en la auditoría de la consola.</Explain>
    </ConsoleAction>
  );
}
