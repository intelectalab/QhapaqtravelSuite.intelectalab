"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { BadgeCheck, KeyRound, ListOrdered, LogIn, MailCheck, MousePointerClick, type LucideIcon } from "lucide-react";
import { useState } from "react";
import { saveGoogleSignup } from "@/app/plataforma/(consola)/integraciones/alta-con-google/actions";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { formatDateTime } from "@/lib/format";
import type { GoogleSignupSummary } from "@/lib/google-signup";
import type { Tone } from "@/lib/tone";

const STATUS: Record<GoogleSignupSummary["status"], { label: string; tone: Tone }> = {
  activa: { label: "Activa", tone: "ok" },
  incompleta: { label: "Faltan claves", tone: "warn" },
  apagada: { label: "Apagada", tone: "mute" },
};

const FLOW: { icon: LucideIcon; title: string; text: string }[] = [
  { icon: MousePointerClick, title: "Continuar con Google", text: "El botón aparece en el paso de datos de la suscripción solo si esta conexión está activa." },
  { icon: LogIn, title: "Elige su cuenta", text: "Google pide permiso para compartir nombre y correo. Nada más." },
  { icon: MailCheck, title: "Correo verificado", text: "Vuelve al formulario con el nombre y el correo puestos; el correo queda bloqueado." },
  { icon: BadgeCheck, title: "Alta registrada", text: "La auditoría del alta dice que el correo se verificó con Google." },
];

function GoogleFields({ google }: { google: GoogleSignupSummary }) {
  const [enabled, setEnabled] = useState(google.enabled);
  return (
    <>
      <SwitchField label="Mostrar «Continuar con Google» en la suscripción" name="enabled" checked={enabled} onCheckedChange={setEnabled} hint="Necesita el ID de cliente y el secreto. Apagado, el formulario funciona igual sin el botón." />
      <TextField label="ID de cliente" name="client_id" defaultValue={google.client_id} placeholder="123456789012-xxxx.apps.googleusercontent.com" autoComplete="off" hint="En Google Cloud › APIs y servicios › Credenciales › ID de cliente de OAuth (aplicación web)." />
      <TextField label="Secreto del cliente" name="client_secret" type="password" revealable autoComplete="new-password" placeholder={google.secret_set ? `Guardado (${google.secret_hint}). Escribe solo para cambiarlo.` : "GOCSPX-..."} hint="Se guarda cifrado y nunca se vuelve a mostrar." />
    </>
  );
}

export function GoogleSignupCard({ google }: { google: GoogleSignupSummary }) {
  const product = useProduct();
  const status = STATUS[google.status];

  return (
    <div className="grid gap-5 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
      <SectionCard
        index={0}
        icon={KeyRound}
        title="Google Workspace (OAuth)"
        updated={google.updated_at}
        action={
          <EditSection section="google_signup" version={0} action={saveGoogleSignup} title="Alta con Google" description={`Las agencias que se suscriben desde la página de ${product.name} pueden traer su nombre y su correo verificado desde su cuenta de Google. Cada cambio queda en la auditoría.`}>
            <GoogleFields google={google} />
          </EditSection>
        }
      >
        <FieldList
          fields={[
            { label: "Estado", value: <Badge tone={status.tone}>{status.label}</Badge> },
            { label: "ID de cliente", value: google.client_id ? <span className="break-all font-mono text-[12.5px]">{google.client_id}</span> : "Sin configurar" },
            { label: "Secreto", value: google.secret_set ? <span className="font-mono text-[12.5px]">{google.secret_hint}</span> : "Sin configurar" },
            { label: "URI de redirección autorizado", value: <span className="break-all font-mono text-[12.5px]">{google.redirect_uri}</span> },
            { label: "Origen de JavaScript autorizado", value: <span className="break-all font-mono text-[12.5px]">{google.javascript_origin}</span> },
            { label: "Último uso", value: google.last_signup_at ? formatDateTime(google.last_signup_at) : "Nadie se suscribió con Google todavía" },
          ]}
        />
        {google.status !== "activa" && <p className="mt-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">Mientras no esté activa, el botón no aparece y la suscripción se hace solo con el formulario.</p>}
      </SectionCard>
      <Card className="lift">
        <TintCardTitle icon={ListOrdered} title="Así lo vive la agencia" />
        <ol className="mt-1 grid gap-2">
          {FLOW.map((step, index) => (
            <li key={step.title} className="group flex items-start gap-3 rounded-xl border border-line-2 p-3 transition hover:border-line hover:bg-surface-2">
              <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-surface-2 text-accent transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110">
                <step.icon size={16} />
              </span>
              <span className="min-w-0">
                <span className="block text-[13px] font-semibold">{index + 1}. {step.title}</span>
                <span className="block text-[12.5px] text-fg-2">{step.text}</span>
              </span>
            </li>
          ))}
        </ol>
      </Card>
    </div>
  );
}
