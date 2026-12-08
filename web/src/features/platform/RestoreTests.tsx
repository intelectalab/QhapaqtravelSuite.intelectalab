"use client";

import { CalendarClock, FlaskConical, ShieldCheck, TriangleAlert } from "lucide-react";
import { useState } from "react";
import { startRestoreTest } from "@/app/plataforma/(consola)/respaldos/actions";
import { DataTable } from "@/components/table/DataTable";
import type { Column, MetricFilter } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { FieldError } from "@/components/ui/FieldError";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { TextField } from "@/components/ui/TextField";
import { formatDateTime, formatNumber } from "@/lib/format";
import { type PlatformBackupItem, type RestoreTestsOverview, STATUS_LABEL, STATUS_TONE } from "@/lib/platformBackups";
import type { ConsoleResult } from "@/lib/server/platformConsole";

const initial: ConsoleResult = { message: null, done: false };

export function RestoreTests({ data, copies }: { data: RestoreTestsOverview; copies: PlatformBackupItem[] }) {
  const sources = new Map(copies.map((copy) => [copy.id, copy]));
  const columns: Column<PlatformBackupItem>[] = [
    {
      id: "when",
      header: "Prueba",
      mobile: "title",
      cell: (item) => (
        <span className="block min-w-0">
          <b className="block text-[13.5px] font-semibold">{formatDateTime(item.started_at, false)}</b>
          <span className="text-[11.5px] text-fg-3">{item.requested_by ? `Manual · ${item.requested_by}` : "Automática del mes"}</span>
        </span>
      ),
    },
    {
      id: "source",
      header: "Copia probada",
      cell: (item) => {
        const source = item.source_id ? sources.get(item.source_id) : undefined;
        return <span className="text-[12.5px] text-fg-2">{source ? `${source.kind_label} del ${formatDateTime(source.started_at, false)}` : "Copia que ya no está en el servidor"}</span>;
      },
    },
    {
      id: "result",
      header: "Resultado",
      cell: (item) => (
        <span className="flex items-center gap-1.5">
          <Badge tone={STATUS_TONE[item.status]} status={item.status}>{item.status === "ok" ? "Idéntica" : STATUS_LABEL[item.status]}</Badge>
          {item.status === "fallido" && (
            <InfoTip label="Diferencias">
              {item.error}
              {item.result && item.result.differences.length > 0 && (
                <ul className="mt-2 flex flex-col gap-1">
                  {item.result.differences.slice(0, 12).map((difference) => (
                    <li key={`${difference.table}-${difference.issue}`} className="text-[12px]">
                      <b className="font-mono">{difference.table}</b> · {difference.issue}
                      {difference.expected !== null ? ` (esperadas ${formatNumber(difference.expected)}${difference.found !== null ? `, encontradas ${formatNumber(difference.found)}` : ""})` : ""}
                    </li>
                  ))}
                </ul>
              )}
            </InfoTip>
          )}
        </span>
      ),
    },
    { id: "checked", header: "Comprobado", wideOnly: true, cell: (item) => <span className="text-[12.5px] text-fg-2">{item.result?.tables_checked ? `${item.result.tables_checked} tablas · ${formatNumber(item.result.rows_checked ?? 0)} filas · ${item.result.rls_tables ?? 0} con RLS` : "—"}</span> },
    { id: "duration", header: "Duración", cell: (item) => <span className="font-mono text-[12.5px] text-fg-2">{item.result ? `${Math.round(item.result.duration_s)} s` : "—"}</span> },
  ];
  const metrics: MetricFilter<PlatformBackupItem>[] = [
    { id: "ok", label: "Idénticas", tone: "ok", icon: <ShieldCheck size={19} />, display: String(data.items.filter((item) => item.status === "ok").length), note: data.last?.finished_at ? `Última el ${formatDateTime(data.last.finished_at, false)}` : "Ninguna todavía", info: <p>Pruebas en las que la copia restaurada tuvo exactamente las mismas filas por tabla y las mismas tablas con RLS que al copiarse.</p>, matches: (item) => item.status === "ok" },
    { id: "failed", label: "Con diferencias", tone: "bad", icon: <TriangleAlert size={19} />, display: String(data.items.filter((item) => item.status === "fallido").length), note: "Revisa el detalle de cada una", info: <p>Pruebas que no pudieron restaurar la copia o que encontraron tablas o filas distintas.</p>, matches: (item) => item.status === "fallido" },
    { id: "next", label: "Próxima automática", tone: "t1", icon: <CalendarClock size={19} />, display: formatDateTime(data.next_automatic_at, false), note: "Cada mes, el día 1", info: <p>La copia diaria del día 1 de cada mes se restaura sola en una base temporal y se compara. La base temporal se borra al terminar.</p>, matches: (item) => !item.requested_by },
  ];

  return (
    <DataTable
      screen="plataforma-respaldos-pruebas"
      rows={data.items}
      columns={columns}
      getKey={(item) => item.id}
      rowData={(item) => ({ "data-id": item.id, "data-status": item.status })}
      entityLabel="pruebas"
      searchText={(item) => `${item.started_at} ${item.requested_by ?? "automatica"} ${item.error ?? ""}`}
      searchPlaceholder="Buscar fecha o persona"
      metrics={metrics}
      emptyTitle="Todavía no se probó restaurar ninguna copia"
      toolbarEnd={<StartTestAction copies={copies} />}
    />
  );
}

function StartTestAction({ copies }: { copies: PlatformBackupItem[] }) {
  const [selected, setSelected] = useState(copies[0]?.id ?? "");
  const copy = copies.find((item) => item.id === selected);
  return (
    <PanelAction<ConsoleResult>
      label="Probar restauración"
      icon={<FlaskConical size={15} />}
      variant="primary"
      size="sm"
      formId="backup-restore-test"
      title="Probar una restauración"
      description="Restaura la copia en una base temporal, compara tabla por tabla y la borra. No toca la base en uso."
      submitLabel="Probar"
      action={startRestoreTest}
      initial={initial}
      successToast="Prueba en cola. El resultado aparece en esta lista."
      testId="backup-restore-test"
    >
      {(state) => (
        <div className="flex flex-col gap-4">
          <SelectField label="Copia" name="backup_id" value={selected} onChange={setSelected} options={copies.map((item) => ({ value: item.id, label: `${item.kind_label} del ${formatDateTime(item.started_at, false)}` }))} hint={copies.length === 0 ? "No hay copias correctas en este servidor." : undefined} />
          {copy?.encrypted && <TextField label="Clave privada" name="private_key" type="password" revealable autoComplete="off" hint="La copia está cifrada. Se usa para abrirla y no se guarda." placeholder="AGE-SECRET-KEY-1…" />}
          <FieldError message={state.message} />
        </div>
      )}
    </PanelAction>
  );
}
