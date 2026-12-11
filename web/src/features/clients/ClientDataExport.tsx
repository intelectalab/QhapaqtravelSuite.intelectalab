"use client";

import { Download, FileArchive, LoaderCircle, PackageOpen } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState, useTransition } from "react";
import { clientDataExportLink, requestClientDataExport, type ClientExportState } from "@/app/(backoffice)/crm/clientes/datos-actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { toast } from "@/components/ui/Toast";
import type { ClientDataExport as ExportRow, ClientDetail } from "@/lib/clients";
import { formatDate, formatDateTime } from "@/lib/format";
import { formatBytes } from "@/lib/platform";

const initial: ClientExportState = { message: null, done: false };

const STATUS: Record<ExportRow["status"], { label: string; tone: "ok" | "warn" | "bad" | "mute" | "info" }> = {
  en_cola: { label: "En cola", tone: "info" },
  procesando: { label: "Armándose", tone: "info" },
  disponible: { label: "Listo", tone: "ok" },
  fallido: { label: "Falló", tone: "bad" },
  vencido: { label: "Vencido", tone: "mute" },
};

export function ClientDataExportAction({ client }: { client: Pick<ClientDetail, "id" | "name" | "arcoRequests"> }) {
  const router = useRouter();
  return (
    <PanelAction<ClientExportState>
      label="Exportar sus datos"
      icon={<PackageOpen size={16} />}
      variant="ghost"
      formId={`client-data-export-${client.id}`}
      title="Exportar sus datos"
      description={`Derecho de acceso (Ley 29733). Se arma un ZIP con los datos de ${client.name}: ficha, contactos, cotizaciones, reservas, pagos, mensajes y documentos, en JSON y en un resumen PDF.`}
      submitLabel="Armar paquete"
      action={requestClientDataExport}
      initial={initial}
      testId="client-data-export"
      onDone={() => {
        toast("El paquete se está armando. Te avisamos cuando esté listo.", "ok");
        router.refresh();
      }}
    >
      {() => (
        <>
          <input type="hidden" name="code" value={client.id} />
          <p className="rounded-xl bg-surface-2 px-3.5 py-3 text-[13px] text-fg-2">Se arma en segundo plano. El enlace de descarga dura unos minutos y el paquete se borra a los 7 días. Cada solicitud y cada descarga quedan en la auditoría.</p>
          {client.arcoRequests.length > 0 && (
            <SelectField
              label="Solicitud que atiende"
              name="case"
              defaultValue={client.arcoRequests[0].code}
              options={[{ value: "", label: "Ninguna" }, ...client.arcoRequests.map((request) => ({ value: request.code, label: `${request.code} · ${request.subject.replace("Solicitud ARCO · ", "")}` }))]}
              hint="Queda anotada en el paquete y en la auditoría."
            />
          )}
        </>
      )}
    </PanelAction>
  );
}

export function ClientDataExportList({ rows }: { rows: ExportRow[] }) {
  const router = useRouter();
  const [pending, startTransition] = useTransition();
  const [working, setWorking] = useState<string | null>(null);
  const waiting = rows.some((row) => row.status === "en_cola" || row.status === "procesando");

  useEffect(() => {
    if (!waiting) return;
    const timer = window.setTimeout(() => router.refresh(), 5000);
    return () => window.clearTimeout(timer);
  }, [waiting, rows, router]);

  if (rows.length === 0) return null;

  const download = (row: ExportRow) =>
    startTransition(async () => {
      setWorking(row.id);
      const result = await clientDataExportLink(row.id);
      setWorking(null);
      if (result.url) window.location.assign(result.url);
      else toast(result.message ?? "No pudimos preparar la descarga.", "bad");
    });

  return (
    <ul data-testid="client-data-exports" className="mt-3 flex flex-col gap-1.5">
      {rows.slice(0, 4).map((row) => {
        const status = STATUS[row.status];
        return (
          <li key={row.id} className="flex items-center gap-2.5 rounded-[11px] px-2 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
            <FileArchive size={15} className="flex-none text-fg-3" />
            <span className="min-w-0 flex-1">
              <b className="font-semibold">{row.code}</b>
              <span className="block truncate text-[11.5px] text-fg-3">
                {formatDateTime(row.created_at, false)}
                {row.requested_by ? ` · ${row.requested_by}` : ""}
                {row.status === "disponible" ? ` · ${formatBytes(row.size_bytes ?? 0)} · hasta el ${formatDate(row.expires_at)}` : ""}
              </span>
            </span>
            <Badge tone={status.tone}>{status.label}</Badge>
            {row.status === "disponible" ? (
              <Button size="sm" variant="ghost" iconOnly aria-label={`Descargar ${row.code}`} disabled={pending} onClick={() => download(row)} icon={working === row.id ? <LoaderCircle size={15} className="animate-spin" /> : <Download size={15} />} />
            ) : null}
          </li>
        );
      })}
    </ul>
  );
}
