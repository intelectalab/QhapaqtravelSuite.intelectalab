"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { BookOpenCheck, Clock3, Coins, Headset, MessageCircle, ShieldCheck, type LucideIcon } from "lucide-react";
import Link from "next/link";
import { useState } from "react";
import { saveLandingChat } from "@/app/plataforma/(consola)/marketing-vitrina/chatbot/actions";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { formatNumber } from "@/lib/format";
import type { LandingChatSummary, LandingChatUsage } from "@/lib/landing-chat";
import type { Tone } from "@/lib/tone";

const STATUS: Record<LandingChatSummary["status"], { label: string; tone: Tone }> = {
  activo: { label: "Encendido", tone: "ok" },
  sin_ia: { label: "Sin IA conectada", tone: "warn" },
  apagado: { label: "Apagado", tone: "mute" },
};

const RULES: { icon: LucideIcon; title: string; text: string }[] = [
  { icon: BookOpenCheck, title: "Solo lo publicado", text: "Responde con los planes, precios, adicionales y artículos vigentes. No inventa precios ni funciones." },
  { icon: Headset, title: "Paso a una persona", text: "Si no sabe o se lo piden, ofrece hablar con ventas: WhatsApp en horario de atención o formulario fuera de él." },
  { icon: ShieldCheck, title: "Datos mínimos", text: "Pide el correo solo para una demo o ventas, con aviso de privacidad. Nunca tarjetas ni contraseñas." },
  { icon: Clock3, title: "Carga diferida", text: "Aparece a los 3 segundos o con la primera interacción, y nunca en el alta ni en la bienvenida." },
];

function LandingChatFields({ chat }: { chat: LandingChatSummary }) {
  const product = useProduct();
  const [enabled, setEnabled] = useState(chat.enabled);
  const [maxFrom, maxTo] = chat.limits.max_messages;
  const [ipFrom, ipTo] = chat.limits.per_ip_hour;
  const [keepFrom, keepTo] = chat.limits.retention_days;
  return (
    <>
      <SwitchField label={`Mostrar a ${product.assistant} en la landing`} name="enabled" checked={enabled} onCheckedChange={setEnabled} hint={chat.ai_ready ? "El botón aparece en el inicio y en las páginas del software." : "Primero conecta OpenAI en Integraciones › Inteligencia artificial."} />
      <TextArea label="Mensaje de bienvenida" name="welcome" defaultValue={chat.welcome} rows={3} maxLength={280} hint="Lo primero que lee el visitante al abrir el chat. De 10 a 280 caracteres." />
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField label="Preguntas por conversación" name="max_messages" type="number" min={maxFrom} max={maxTo} defaultValue={chat.max_messages} hint={`De ${maxFrom} a ${maxTo}. Luego ofrece dejar los datos.`} />
        <TextField label="Preguntas por hora por IP" name="per_ip_hour" type="number" min={ipFrom} max={ipTo} defaultValue={chat.per_ip_hour} hint={`De ${ipFrom} a ${ipTo}. Frena el abuso y el gasto de IA.`} />
      </div>
      <TextField label="WhatsApp del equipo comercial" name="whatsapp" defaultValue={chat.whatsapp ?? ""} placeholder="+51 987 654 321" autoComplete="off" hint={`Se ofrece solo en horario: ${chat.hours.toLowerCase()}. Vacío, ${product.assistant} ofrece el formulario.`} />
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField label="Correo del equipo comercial" name="sales_email" type="email" defaultValue={chat.sales_email ?? ""} placeholder="ventas@kipucontrol.com" autoComplete="off" hint="Recibe el resumen cuando alguien pide una persona o deja sus datos. Vacío, lo reciben los Super Admin." />
        <TextField label="Días que se guardan las conversaciones" name="retention_days" type="number" min={keepFrom} max={keepTo} defaultValue={chat.retention_days} hint={`De ${keepFrom} a ${keepTo}. Luego se borran solas cada noche.`} />
      </div>
    </>
  );
}

export function LandingChatSettings({ chat }: { chat: LandingChatSummary }) {
  const product = useProduct();
  const status = STATUS[chat.status];

  return (
    <div className="grid gap-5 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
      <SectionCard
        index={0}
        icon={MessageCircle}
        title={`${product.assistant} en la landing`}
        updated={chat.updated_at}
        action={
          <EditSection section="landing_chat" version={0} action={saveLandingChat} title={`Chatbot ${product.assistant}`} description={`Asistente con IA de la página comercial de ${product.name}. Responde dudas de agencias con la información publicada y pasa a ventas cuando hace falta.`}>
            <LandingChatFields chat={chat} />
          </EditSection>
        }
      >
        <FieldList
          fields={[
            { label: "Estado", value: <Badge tone={status.tone}>{status.label}</Badge> },
            { label: "Inteligencia artificial", value: chat.ai_ready ? "OpenAI conectado" : <Link href="/plataforma/integraciones/inteligencia-artificial" className="font-semibold text-accent hover:underline">Conectar OpenAI</Link> },
            { label: "Bienvenida", value: chat.welcome },
            { label: "Límites", value: `${chat.max_messages} preguntas por conversación · ${chat.per_ip_hour} por hora por IP` },
            { label: "WhatsApp de ventas", value: chat.whatsapp ? <span className="font-mono text-[12.5px]">+{chat.whatsapp}</span> : "Sin número: ofrece el formulario" },
            { label: "Horario de atención", value: chat.hours },
            { label: "Avisos a ventas", value: chat.sales_email ?? "Super Admin activos" },
            { label: "Conversaciones guardadas", value: `${chat.retention_days} días (${formatNumber(chat.usage.stored)} guardadas ahora)` },
          ]}
        />
        {chat.status === "sin_ia" && <p className="mt-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">Está encendido, pero los visitantes no lo ven hasta que la clave de OpenAI esté guardada y probada.</p>}
      </SectionCard>
      <Card className="lift">
        <TintCardTitle icon={ShieldCheck} title={`Cómo responde ${product.assistant}`} aside={<Badge tone={status.tone}>{status.label}</Badge>} />
        <ul className="mt-1 grid gap-2">
          {RULES.map((rule) => (
            <li key={rule.title} className="group flex items-start gap-3 rounded-xl border border-line-2 p-3 transition hover:border-line hover:bg-surface-2">
              <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-surface-2 text-accent transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110">
                <rule.icon size={16} />
              </span>
              <span className="min-w-0">
                <span className="block text-[13px] font-semibold">{rule.title}</span>
                <span className="block text-[12.5px] text-fg-2">{rule.text}</span>
              </span>
            </li>
          ))}
        </ul>
        <p className="mt-3 text-[12px] text-fg-3">Los datos que deja el visitante llegan a Solicitudes de demo con la conversación adjunta.</p>
      </Card>
      <div className="xl:col-span-2">
        <KipuUsageCard usage={chat.usage} />
      </div>
    </div>
  );
}

export function KipuUsageCard({ usage }: { usage: LandingChatUsage }) {
  const product = useProduct();
  const tiles = [
    { label: "Conversaciones", value: formatNumber(usage.conversations) },
    { label: "Preguntas", value: formatNumber(usage.questions) },
    { label: "Pidieron una persona", value: formatNumber(usage.handoffs) },
    { label: "Dejaron sus datos", value: formatNumber(usage.leads) },
    { label: "Tokens de entrada y salida", value: `${formatNumber(usage.tokens_in)} · ${formatNumber(usage.tokens_out)}` },
    { label: "Costo estimado", value: `US$ ${usage.cost_usd}` },
  ];
  return (
    <Card className="lift">
      <TintCardTitle icon={Coins} title={`Uso de ${product.assistant} en ${usage.month}`} />
      <ul className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
        {tiles.map((tile) => (
          <li key={tile.label} className="rounded-xl border border-line-2 px-3 py-2.5 transition hover:-translate-y-0.5 hover:border-line hover:bg-surface-2">
            <span className="block text-[12px] text-fg-3">{tile.label}</span>
            <span className="mt-0.5 block text-[15px] font-semibold tabular-nums">{tile.value}</span>
          </li>
        ))}
      </ul>
      <p className="mt-3 text-[12px] text-fg-3">El costo usa los precios por millón de tokens de Integraciones › Inteligencia artificial. La plataforma lo paga: no descuenta créditos de ninguna agencia.</p>
    </Card>
  );
}
