"use client";

import { CalendarClock, DatabaseBackup, HardDrive, History, LoaderCircle } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState, useTransition } from "react";
import { requestBackup, saveBackupSchedule } from "@/app/(backoffice)/admin/respaldos/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions } from "@/components/table/RowActions";
import type { Column, MetricFilter } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { DownloadButton } from "@/components/ui/DownloadButton";
import { FieldError } from "@/components/ui/FieldError";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction, type PanelActionState } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { TimeField } from "@/components/ui/TimeField";
import { toast } from "@/components/ui/Toast";
import { BACKUP_TONES, type BackupItem, type BackupSchedule, type BackupsOverview, describeSchedule, WEEKDAYS } from "@/lib/backups";
import { formatDateTime, formatNumber } from "@/lib/format";
import { formatBytes } from "@/lib/platform";

const REFRESH_MS = 8000;

const initial: PanelActionState = { message: null, done: false };

export function BackupsPanel({ data }: { data: BackupsOverview }) {
  const router = useRouter();
  const busy = data.summary.in_progress !== null;
  useEffect(() => {
    if (!busy) return;
    const timer = window.setInterval(() => router.refresh(), REFRESH_MS);
    return () => window.clearInterval(timer);
  }, [busy, router]);

  const last = data.summary.last;
  const lastItem = last ? data.items.find((item) => item.code === last.code) : undefined;
  const columns: Column<BackupItem>[] = [
    {
      id: "code",
      header: "Copia",
      mobile: "title",
      cell: (item) => (
        <span className="block min-w-0">
          <b className="block font-mono text-[13px] font-semibold">{item.code}</b>
          <span className="text-[11.5px] text-fg-3">{item.trigger_label}{item.requested_by ? ` · ${item.requested_by}` : ""}</span>
        </span>
      ),
    },
    {
      id: "status",
      header: "Estado",
      cell: (item) => (
        <span className="flex items-center gap-1.5">
          <Badge tone={BACKUP_TONES[item.status]} status={item.status}>{item.status_label}</Badge>
          {item.error && <InfoTip label="Qué pasó">{item.error}</InfoTip>}
        </span>
      ),
    },
    { id: "content", header: "Contenido", wideOnly: true, cell: (item) => <span className="text-[12.5px] text-fg-2">{item.sheets > 0 ? `${formatNumber(item.rows)} filas en ${item.sheets} hojas` : "—"}</span> },
    { id: "size", header: "Tamaño", cell: (item) => <span className="font-mono text-[12.5px] text-fg-2">{item.size_bytes ? formatBytes(item.size_bytes) : "—"}</span> },
    { id: "created", header: "Pedida", cell: (item) => <span className="whitespace-nowrap text-[12.5px] text-fg-3">{formatDateTime(item.created_at, false)}</span> },
    { id: "expires", header: "Disponible hasta", wideOnly: true, cell: (item) => <span className="whitespace-nowrap text-[12.5px] text-fg-3">{item.status === "disponible" ? formatDateTime(item.expires_at, false) : "—"}</span> },
    {
      id: "actions",
      header: "",
      align: "right",
      mobile: "detail",
      cell: (item) => (
        <RowActions>
          {item.can_download && <DownloadButton href={`/admin/respaldos/${encodeURIComponent(item.code)}/descargar`} label={`Descargar ${item.code}`} pendingLabel="Descargando…" size="sm" variant="ghost" iconOnly testId={`backup-download:${item.code}`} />}
        </RowActions>
      ),
    },
  ];
  const metrics: MetricFilter<BackupItem>[] = [
    {
      id: "last",
      label: "Última copia",
      tone: "ok",
      icon: <History size={19} />,
      display: last?.finished_at ? formatDateTime(last.finished_at, false) : "Sin copias",
      note: last ? `Se puede descargar hasta el ${formatDateTime(last.expires_at, false)}` : "Pide la primera con «Hacer respaldo ahora»",
      info: <p>La copia lista más reciente. Cada copia queda disponible {data.options.retention_days} días y luego se borra sola.</p>,
      matches: (item) => item.status === "disponible",
    },
    {
      id: "next",
      label: "Próxima programada",
      tone: "t1",
      icon: <CalendarClock size={19} />,
      display: data.summary.next_scheduled_at ? formatDateTime(data.summary.next_scheduled_at, false) : "Sin programar",
      note: describeSchedule(data.schedule),
      info: <p>Según la programación guardada en «Programar». Las copias programadas te llegan por correo cuando están listas.</p>,
      matches: (item) => item.trigger === "programado",
    },
    {
      id: "size",
      label: "Espacio de la última",
      tone: "violet",
      icon: <HardDrive size={19} />,
      display: last?.size_bytes ? formatBytes(last.size_bytes) : "—",
      note: lastItem && lastItem.sheets > 0 ? `${formatNumber(lastItem.rows)} filas y los archivos subidos` : undefined,
      info: <p>Tamaño del ZIP de la última copia: un Excel con una hoja por tabla y todos los archivos de la agencia (fotos, PDF, documentos).</p>,
      matches: (item) => item.code === last?.code,
    },
  ];
  return (
    <DataTable
      screen="admin-respaldos"
      rows={data.items}
      columns={columns}
      getKey={(item) => item.code}
      rowData={(item) => ({ "data-code": item.code, "data-status": item.status })}
      entityLabel="copias"
      searchText={(item) => `${item.code} ${item.trigger_label} ${item.requested_by ?? ""} ${item.status_label}`}
      searchPlaceholder="Buscar código o persona"
      metrics={metrics}
      emptyTitle="Aún no hay copias"
      toolbarEnd={
        <span className="flex items-center gap-2">
          <ScheduleAction schedule={data.schedule} frequencies={data.options.frequencies} />
          <RequestBackupButton busy={busy} retention={data.options.retention_days} />
        </span>
      }
    />
  );
}

function RequestBackupButton({ busy, retention }: { busy: boolean; retention: number }) {
  const router = useRouter();
  const [pending, start] = useTransition();
  const [message, setMessage] = useState<string | null>(null);
  const run = () =>
    start(async () => {
      const result = await requestBackup();
      setMessage(result.done ? null : result.message);
      if (result.done) {
        toast(`Preparando el respaldo. Te avisaremos cuando esté listo; estará disponible ${retention} días.`, "ok");
        router.refresh();
      }
    });
  return (
    <span className="relative flex items-center gap-1">
      <Button size="sm" onClick={run} disabled={busy || pending} data-testid="backup-request" icon={pending || busy ? <LoaderCircle size={15} className="animate-spin" /> : <DatabaseBackup size={15} />}>
        Hacer respaldo ahora
      </Button>
      {busy && <InfoTip label="Por qué no está disponible">Ya hay un respaldo en curso. Cuando termine podrás pedir otro; esta lista se actualiza sola.</InfoTip>}
      {message && <span className="absolute right-0 top-full z-10 mt-1.5 w-max max-w-[280px]"><FieldError message={message} /></span>}
    </span>
  );
}

function ScheduleAction({ schedule, frequencies }: { schedule: BackupSchedule; frequencies: { value: string; label: string }[] }) {
  const [frequency, setFrequency] = useState<string>(schedule.frequency);
  return (
    <PanelAction<PanelActionState>
      label="Programar"
      icon={<CalendarClock size={15} />}
      size="sm"
      formId="backup-schedule"
      title="Copia programada"
      description="La agencia arma una copia completa sola y te avisa por correo cuando está lista para descargar."
      submitLabel="Guardar programación"
      action={saveBackupSchedule}
      initial={initial}
      successToast="Programación guardada."
      testId="backup-schedule"
    >
      {(state) => (
        <div className="flex flex-col gap-4">
          <ChoiceGroup label="Frecuencia" name="frequency" options={frequencies} defaultValue={schedule.frequency} onChange={setFrequency} />
          {frequency === "weekly" && <SelectField label="Día de la semana" name="weekday" defaultValue={String(schedule.weekday ?? 1)} options={WEEKDAYS.map((day, index) => ({ value: String(index + 1), label: day.charAt(0).toUpperCase() + day.slice(1) }))} />}
          {frequency === "monthly" && <SelectField label="Día del mes" name="monthday" defaultValue={String(schedule.monthday ?? 1)} hint="Hasta el 28, para que ningún mes se quede sin copia." options={Array.from({ length: 28 }, (_, index) => ({ value: String(index + 1), label: String(index + 1) }))} />}
          {frequency === "off" && <input type="hidden" name="time" value={schedule.time} />}
          {frequency !== "off" && <TimeField label="Hora" name="time" defaultValue={schedule.time} hint="Hora de Lima. Mejor de madrugada, cuando nadie trabaja." />}
          <FieldError message={state.message} />
        </div>
      )}
    </PanelAction>
  );
}
