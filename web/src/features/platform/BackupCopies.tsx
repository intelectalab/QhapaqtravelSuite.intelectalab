"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { CloudUpload, Download, FolderOutput, HardDrive, History, Lock, TriangleAlert } from "lucide-react";
import { useState } from "react";
import { extractTenant } from "@/app/plataforma/(consola)/respaldos/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions } from "@/components/table/RowActions";
import type { Column, MetricFilter } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { DownloadButton } from "@/components/ui/DownloadButton";
import { FieldError } from "@/components/ui/FieldError";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SidePanel } from "@/components/ui/SidePanel";
import { SimpleTable } from "@/components/ui/SimpleTable";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { formatDateTime, formatNumber } from "@/lib/format";
import { formatBytes } from "@/lib/platform";
import { type ExtractionsOverview, LOCATION_LABEL, type PlatformBackupItem, STATUS_LABEL, STATUS_TONE, stepsSummary } from "@/lib/platformBackups";
import type { ConsoleResult } from "@/lib/server/platformConsole";

const initial: ConsoleResult = { message: null, done: false };

export interface TenantOption {
  id: string;
  name: string;
}

export function BackupCopies({ items, extractions, tenants, tenant }: { items: PlatformBackupItem[]; extractions: ExtractionsOverview; tenants: TenantOption[]; tenant?: string }) {
  const eligible = new Set(extractions.copies.map((copy) => copy.id));
  const columns: Column<PlatformBackupItem>[] = [
    {
      id: "copy",
      header: "Copia",
      mobile: "title",
      cell: (item) => (
        <span className="block min-w-0">
          <b className="block text-[13.5px] font-semibold">{formatDateTime(item.started_at, false)}</b>
          <span className="text-[11.5px] text-fg-3">{item.kind_label}{item.requested_by ? ` · ${item.requested_by}` : ""}</span>
        </span>
      ),
    },
    {
      id: "status",
      header: "Estado",
      cell: (item) => (
        <span className="flex items-center gap-1.5">
          <Badge tone={STATUS_TONE[item.status]} status={item.status}>{STATUS_LABEL[item.status]}</Badge>
          {(item.error || item.steps.length > 0) && <InfoTip label="Pasos de la copia">{item.error ?? stepsSummary(item.steps)}{item.steps.length > 0 && <StepList item={item} />}</InfoTip>}
        </span>
      ),
    },
    {
      id: "where",
      header: "Dónde está",
      cell: (item) => (
        <span className="flex items-center gap-1.5 text-[12.5px] text-fg-2">
          {LOCATION_LABEL[item.location]}
          {item.remote_status === "fallido" && <InfoTip label="Por qué no salió">{item.remote_error ?? "El destino externo no respondió."}</InfoTip>}
        </span>
      ),
    },
    { id: "content", header: "Contenido", wideOnly: true, cell: (item) => <span className="text-[12.5px] text-fg-2">{item.tables ? `${formatNumber(item.rows ?? 0)} filas en ${item.tables} tablas · ${formatNumber(item.files ?? 0)} archivos` : "—"}</span> },
    {
      id: "size",
      header: "Tamaño",
      cell: (item) => (
        <span className="flex items-center gap-1.5 font-mono text-[12.5px] text-fg-2">
          {item.size_bytes ? formatBytes(item.size_bytes) : "—"}
          {item.encrypted && <Lock size={13} aria-label="Cifrada" className="text-ok" />}
        </span>
      ),
    },
    {
      id: "actions",
      header: "",
      align: "right",
      mobile: "detail",
      cell: (item) =>
        eligible.has(item.id) ? (
          <RowActions>
            <ExtractAction copy={item} tenants={tenants} tenant={tenant} />
            <DownloadCopyAction copy={item} />
          </RowActions>
        ) : null,
    },
  ];
  const metrics: MetricFilter<PlatformBackupItem>[] = [
    { id: "ok", label: "Correctas", icon: <History size={19} />, display: String(items.filter((item) => item.status === "ok").length), note: "Se pueden restaurar o extraer", info: <p>Copias diarias y previas a una actualización que terminaron sin errores (platform_backups).</p>, matches: (item) => item.status === "ok" },
    { id: "remote", label: "Fuera del servidor", icon: <CloudUpload size={19} />, display: String(items.filter((item) => item.location === "ambos" || item.location === "externo").length), note: "En el destino externo", info: <p>Copias que llegaron al destino externo. Si el servidor se pierde, son las que quedan.</p>, matches: (item) => item.location === "ambos" || item.location === "externo" },
    { id: "problems", label: "Con problemas", icon: <TriangleAlert size={19} />, display: String(items.filter((item) => item.status === "fallido" || item.remote_status === "fallido").length), note: "Fallaron o no salieron", info: <p>Copias que fallaron o que no pudieron subir al destino externo. El detalle está en el estado de cada fila.</p>, matches: (item) => item.status === "fallido" || item.remote_status === "fallido" },
  ];

  return (
    <>
      <DataTable
        screen="plataforma-respaldos-copias"
        rows={items}
        columns={columns}
        getKey={(item) => item.id}
        rowData={(item) => ({ "data-id": item.id, "data-status": item.status, "data-location": item.location })}
        entityLabel="copias"
        searchText={(item) => `${item.kind_label} ${item.started_at} ${item.requested_by ?? ""} ${LOCATION_LABEL[item.location]}`}
        searchPlaceholder="Buscar fecha o persona"
        metrics={metrics}
        emptyTitle="Aún no hay copias de la plataforma"
      />
      <Extractions data={extractions} tenant={tenant} />
    </>
  );
}

function StepList({ item }: { item: PlatformBackupItem }) {
  return (
    <ul className="mt-2 flex flex-col gap-1">
      {item.steps.map((step) => (
        <li key={step.step} className="flex items-center justify-between gap-3 text-[12px]">
          <span className={step.ok ? "" : "text-bad"}>{step.step}</span>
          <span className="font-mono text-fg-3">{step.ok ? `${step.seconds} s` : "falló"}</span>
        </li>
      ))}
    </ul>
  );
}

function ExtractAction({ copy, tenants, tenant }: { copy: PlatformBackupItem; tenants: TenantOption[]; tenant?: string }) {
  const product = useProduct();
  return (
    <PanelAction<ConsoleResult>
      label="Extraer agencia"
      icon={<FolderOutput size={15} />}
      size="sm"
      variant="ghost"
      formId={`backup-extract-${copy.id}`}
      title="Extraer una agencia"
      description={`De la copia del ${formatDateTime(copy.started_at, false)}. Se restaura en una base temporal y sale un ZIP igual al respaldo que descarga la agencia.`}
      submitLabel="Extraer"
      action={extractTenant}
      initial={initial}
      successToast="Extracción en cola. Aparece abajo cuando esté lista."
      testId={`backup-extract:${copy.id}`}
    >
      {(state) => (
        <div className="flex flex-col gap-4">
          <input type="hidden" name="backup_id" value={copy.id} />
          <SelectField label="Agencia" name="tenant_id" options={tenants.map((item) => ({ value: item.id, label: item.name }))} defaultValue={tenant ?? ""} searchable placeholder="Elige la agencia" />
          <TextArea label="Motivo" name="reason" rows={3} hint="Queda en la auditoría. Por ejemplo: la agencia pidió recuperar sus reservas del 3 de diciembre." />
          {copy.encrypted && <TextField label="Clave privada" name="private_key" type="password" revealable autoComplete="off" hint={`La copia está cifrada. Pega la clave que guardaste fuera de ${product.name}; se usa ahora y no se guarda.`} placeholder="AGE-SECRET-KEY-1…" />}
          <FieldError message={state.message} />
        </div>
      )}
    </PanelAction>
  );
}

function DownloadCopyAction({ copy }: { copy: PlatformBackupItem }) {
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState("");
  const ready = reason.trim().length >= 10;
  return (
    <>
      <Button size="sm" variant="ghost" iconOnly aria-label={`Descargar la copia del ${formatDateTime(copy.started_at, false)}`} onClick={() => setOpen(true)} data-testid={`backup-download:${copy.id}`} icon={<Download size={15} />} />
      <SidePanel
        open={open}
        onOpenChange={setOpen}
        title="Descargar la copia completa"
        description="Contiene los datos de todas las agencias. La descarga queda en la auditoría con tu motivo."
        footer={<div className="flex justify-end">{ready ? <DownloadButton href={`/plataforma/respaldos/copias/${encodeURIComponent(copy.id)}/descargar?reason=${encodeURIComponent(reason.trim())}`} label="Descargar" pendingLabel="Descargando…" variant="primary" testId="backup-download-confirm" /> : <Button variant="primary" disabled>Descargar</Button>}</div>}
      >
        <TextArea label="Motivo" name="reason" rows={3} value={reason} onChange={(event) => setReason(event.target.value)} hint="De 10 a 300 caracteres." />
      </SidePanel>
    </>
  );
}

function Extractions({ data, tenant }: { data: ExtractionsOverview; tenant?: string }) {
  const rows = tenant ? data.items.filter((item) => item.tenant?.id === tenant) : data.items;
  return (
    <Card className="mt-5" >
      <TintCardTitle icon={FolderOutput} title="Extracciones de agencia" aside={`Disponibles ${data.retention_days} días`} />
      <SimpleTable
        testId="backup-extractions"
        columns={[{ header: "Agencia" }, { header: "Estado" }, { header: "Motivo" }, { header: "Pedida" }, { header: "Vence" }, { header: "", align: "right" }]}
        empty={tenant ? "Esta agencia no tiene extracciones." : "Todavía no se extrajo ninguna agencia."}
        rows={rows.map((item) => ({
          key: item.id,
          muted: item.status === "ok" && item.location === "ninguno",
          cells: [
            <b key="tenant" className="font-semibold">{item.tenant?.name ?? "—"}</b>,
            <span key="status" className="flex items-center gap-1.5">
              <Badge tone={STATUS_TONE[item.status]}>{STATUS_LABEL[item.status]}</Badge>
              {item.error && <InfoTip label="Qué pasó">{item.error}</InfoTip>}
            </span>,
            <span key="reason" className="line-clamp-2 text-[12.5px] text-fg-2">{item.reason ?? "—"}</span>,
            <span key="when" className="whitespace-nowrap text-[12.5px] text-fg-3">{formatDateTime(item.started_at, false)}{item.requested_by ? ` · ${item.requested_by}` : ""}</span>,
            <span key="expires" className="whitespace-nowrap text-[12.5px] text-fg-3">{item.expires_at ? formatDateTime(item.expires_at, false) : "—"}</span>,
            item.status === "ok" && item.location !== "ninguno" ? <DownloadButton key="download" href={`/plataforma/respaldos/extracciones/${encodeURIComponent(item.id)}/descargar`} label={`Descargar extracción de ${item.tenant?.name ?? ""}`} pendingLabel="Descargando…" size="sm" variant="ghost" iconOnly testId={`backup-extraction-download:${item.id}`} /> : <span key="download" />,
          ],
        }))}
      />
      <p className="mt-3 flex items-center gap-1.5 text-[12px] text-fg-3"><HardDrive size={13} />Solo se pueden extraer agencias de copias que siguen en este servidor.</p>
    </Card>
  );
}
