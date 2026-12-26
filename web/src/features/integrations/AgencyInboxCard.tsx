"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { FolderInput, Inbox, Loader2, MailOpen, RefreshCw, Server, Settings2, Unplug } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { connectAgencyInbox, disconnectAgencyInbox, syncAgencyInbox } from "@/app/(backoffice)/admin/integraciones/correo-actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { ADMIN_INITIAL, type AdminActionState } from "@/lib/admin";
import { formatDateTime } from "@/lib/format";
import type { AgencyInboxSummary } from "@/lib/integrations";
import type { Tone } from "@/lib/tone";

const STATUS: Record<AgencyInboxSummary["status"], { label: string; tone: Tone }> = {
  leyendo: { label: "Leyendo cada 5 min", tone: "ok" },
  error: { label: "No se pudo leer", tone: "bad" },
  apagado: { label: "Apagado", tone: "mute" },
  sin_correo: { label: "Falta el correo", tone: "warn" },
};

const FIRST_DAYS = [1, 2, 3, 7, 14, 30].map((days) => ({ value: String(days), label: days === 1 ? "El último día" : `Los últimos ${days} días` }));

const ENCRYPTIONS = [
  { value: "ssl", label: "SSL · puerto 993" },
  { value: "tls", label: "STARTTLS · puerto 143" },
  { value: "none", label: "Sin cifrado · puerto 143" },
];

function InboxFields({ inbox }: { inbox: AgencyInboxSummary }) {
  return (
    <>
      <p className="rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-fg-2">
        Usamos la misma cuenta y la misma clave de aplicación de tu correo de salida (<b className="font-semibold text-fg">{inbox.address}</b>). Los correos solo se leen: no se borran ni se marcan como leídos en tu buzón.
      </p>
      {!inbox.preset && (
        <div className="grid gap-3 sm:grid-cols-[1fr_8rem]">
          <TextField label="Servidor IMAP" name="host" required defaultValue={inbox.host ?? ""} maxLength={150} spellCheck={false} placeholder="mail.tuagencia.com" icon={<Server size={17} />} />
          <TextField label="Puerto" name="port" type="number" inputMode="numeric" required defaultValue={String(inbox.port ?? 993)} />
          <SelectField className="sm:col-span-2" label="Cifrado" name="encryption" options={ENCRYPTIONS} defaultValue={inbox.encryption ?? "ssl"} />
        </div>
      )}
      <TextField label="Carpeta" name="folder" defaultValue={inbox.folder} maxLength={80} spellCheck={false} icon={<FolderInput size={17} />} hint="Casi siempre es INBOX, la bandeja de entrada. Cambia solo si tus clientes escriben a una carpeta con filtro." />
      <SelectField label="Primera lectura" name="first_days" options={FIRST_DAYS} defaultValue={String(inbox.first_days ?? 2)} hint="Correos que se traen la primera vez que se lee el buzón. Después solo llegan los nuevos, así que cambiarlo luego no trae correos antiguos." />
    </>
  );
}

function SyncButton() {
  const router = useRouter();
  const [pending, start] = useTransition();
  const [message, setMessage] = useState<string | null>(null);
  return (
    <span className="flex flex-wrap items-center gap-2">
      <Button
        variant="secondary"
        size="sm"
        disabled={pending}
        icon={pending ? <Loader2 size={15} className="animate-spin" /> : <RefreshCw size={15} />}
        onClick={() =>
          start(async () => {
            const result = await syncAgencyInbox();
            setMessage(result.message);
            router.refresh();
          })
        }
      >
        Revisar ahora
      </Button>
      {message && <span className="text-[12.5px] text-fg-2">{message}</span>}
    </span>
  );
}

export function AgencyInboxCard({ inbox }: { inbox: AgencyInboxSummary }) {
  const product = useProduct();
  const status = STATUS[inbox.status];
  const on = inbox.status === "leyendo" || inbox.status === "error";

  return (
    <Card className="mb-5 lift">
      <TintCardTitle
        icon={Inbox}
        title="Correos que llegan a la bandeja"
        aside={
          <span className="flex items-center gap-1.5">
            <Badge tone={status.tone}>{status.label}</Badge>
            <InfoTip>{product.name} revisa tu buzón por IMAP cada 5 minutos y cada correo de un cliente aparece en Mensajes como conversación, con sus adjuntos. Las respuestas del mismo hilo se agrupan.</InfoTip>
          </span>
        }
      />
      {inbox.status === "sin_correo" ? (
        <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[13px] text-fg-2">Conecta primero tu correo de salida: la lectura del buzón usa la misma cuenta.</p>
      ) : (
        <>
          <FieldList
            fields={[
              { label: "Buzón", value: inbox.address },
              { label: "Servidor", value: inbox.host ? `${inbox.host}:${inbox.port ?? ""} · carpeta ${inbox.folder}` : "—" },
              { label: "Última revisión", value: inbox.checked_at ? formatDateTime(inbox.checked_at) : "—" },
              { label: "Primera lectura", value: `Los últimos ${inbox.first_days ?? 2} ${(inbox.first_days ?? 2) === 1 ? "día" : "días"}` },
              { label: "Correos recibidos", value: inbox.last_received_at ? `${inbox.received_total} · el último el ${formatDateTime(inbox.last_received_at)}` : String(inbox.received_total) },
            ]}
          />
          {inbox.status === "error" && inbox.last_error && <p className="mt-3 rounded-xl bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] px-3.5 py-2.5 text-[12.5px] text-bad">{inbox.last_error}</p>}
          <div className="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-line-2 pt-3">
            {on && <SyncButton />}
            {on && (
              <PanelAction<AdminActionState>
                label="Apagar"
                formId="agency-inbox-off"
                title="Dejar de leer el buzón"
                description="Los correos ya recibidos se quedan en la bandeja. Los nuevos dejan de llegar hasta que la vuelvas a activar."
                submitLabel="Apagar"
                action={disconnectAgencyInbox}
                initial={ADMIN_INITIAL}
                successToast="La bandeja dejó de leer tu buzón."
                trigger={(open) => (
                  <Button variant="ghost" size="sm" icon={<Unplug size={15} />} onClick={open}>
                    Apagar
                  </Button>
                )}
              >
                {() => <p className="text-[13px] text-fg-2">Tu correo de salida sigue conectado.</p>}
              </PanelAction>
            )}
            <PanelAction<AdminActionState>
              label={on ? "Ajustar" : "Activar"}
              formId="agency-inbox"
              title="Leer tu buzón en la bandeja"
              description="Al guardar probamos la conexión IMAP con tu correo."
              submitLabel="Probar y guardar"
              action={connectAgencyInbox}
              initial={ADMIN_INITIAL}
              successToast="La bandeja ya lee tu buzón."
              trigger={(open) => (
                <Button variant={on ? "secondary" : "primary"} size="sm" icon={on ? <Settings2 size={15} /> : <MailOpen size={15} />} onClick={open}>
                  {on ? "Ajustar" : "Activar"}
                </Button>
              )}
            >
              {() => <InboxFields inbox={inbox} />}
            </PanelAction>
          </div>
        </>
      )}
    </Card>
  );
}
