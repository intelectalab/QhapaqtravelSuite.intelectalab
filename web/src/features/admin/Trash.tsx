"use client";

import { RotateCcw, Trash2, TriangleAlert } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { restoreRecord } from "@/app/(backoffice)/admin/respaldos/actions";
import { TrashRecordPanel } from "./TrashRecordPanel";
import { DataTable } from "@/components/table/DataTable";
import { RowActions } from "@/components/table/RowActions";
import type { Column, FilterConfig, SortOption } from "@/components/table/types";
import { Avatar } from "@/components/ui/Avatar";
import { Button } from "@/components/ui/Button";
import { toast } from "@/components/ui/Toast";
import { deletedWhen, restoreMessage, type TrashItem, type TrashParent } from "@/lib/backups";
import { formatDateTime } from "@/lib/format";

const WHEN = [
  { value: "hoy", label: "Hoy" },
  { value: "semana", label: "Últimos 7 días" },
  { value: "mes", label: "Últimos 30 días" },
  { value: "antes", label: "Hace más de 30 días" },
];

interface Blocked {
  row: TrashItem;
  message: string;
  parent?: TrashParent;
}

export function TrashTable({ rows }: { rows: TrashItem[] }) {
  const [viewing, setViewing] = useState<TrashItem | null>(null);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [working, setWorking] = useState<string | null>(null);
  const [blocked, setBlocked] = useState<Blocked | null>(null);

  const restore = (table: string, id: string, label: string, row?: TrashItem) =>
    start(async () => {
      setWorking(`${table}:${id}`);
      const result = await restoreRecord(table, id);
      setWorking(null);
      if (result.ok) {
        setBlocked(null);
        toast(`${label} volvió a su módulo.`, "ok");
        router.refresh();
        return;
      }
      setBlocked({ row: row ?? { table, id, label, module: "", deleted_by: null, deleted_at: "", can_restore: true }, message: restoreMessage(result) ?? "", parent: result.parent });
    });

  const columns: Column<TrashItem>[] = [
    {
      id: "label",
      header: "Registro",
      mobile: "title",
      cell: (row) => (
        <span className="block min-w-0">
          <button type="button" data-testid={`trash-view:${row.table}:${row.id}`} onClick={() => setViewing(row)} className="block max-w-full truncate text-left text-[13.5px] font-semibold hover:underline">
            {row.label}
          </button>
          <span className="text-[11.5px] text-fg-3">{row.module}</span>
        </span>
      ),
    },
    {
      id: "by",
      header: "Lo borró",
      cell: (row) =>
        row.deleted_by ? (
          <span className="flex min-w-0 items-center gap-2">
            <Avatar name={row.deleted_by} size="sm" />
            <span className="truncate text-[13px]">{row.deleted_by}</span>
          </span>
        ) : (
          <span className="text-[12.5px] text-fg-3">Sistema</span>
        ),
    },
    { id: "at", header: "Borrado", cell: (row) => <span className="whitespace-nowrap text-[12.5px] text-fg-3">{formatDateTime(row.deleted_at, false)}</span> },
    {
      id: "actions",
      header: "",
      align: "right",
      mobile: "detail",
      cell: (row) => (
        <RowActions>
          {row.can_restore ? (
            <Button size="sm" variant="ghost" data-testid={`trash-restore:${row.table}:${row.id}`} aria-label={`Restaurar ${row.label}`} disabled={pending} icon={<RotateCcw size={14} className={working === `${row.table}:${row.id}` ? "animate-spin" : undefined} />} onClick={() => restore(row.table, row.id, row.label, row)}>
              Restaurar
            </Button>
          ) : (
            <span className="text-[12px] text-fg-3" title="Tu rol no puede restaurar registros de este módulo.">Sin permiso</span>
          )}
        </RowActions>
      ),
    },
  ];
  const unique = (pick: (row: TrashItem) => string | null) =>
    [...new Set(rows.map(pick).filter((value): value is string => Boolean(value)))].sort((a, b) => a.localeCompare(b, "es")).map((value) => ({ value, label: value }));
  const filters: FilterConfig<TrashItem>[] = [
    { id: "module", label: "Módulo", options: unique((row) => row.module), value: (row) => row.module },
    { id: "user", label: "Usuario", options: unique((row) => row.deleted_by), value: (row) => row.deleted_by ?? "" },
    { id: "when", label: "Cuándo", options: WHEN, value: (row) => deletedWhen(row.deleted_at) },
  ];
  const sorts: SortOption<TrashItem>[] = [
    { id: "at", label: "Fecha de borrado", type: "date", value: (row) => row.deleted_at },
    { id: "label", label: "Registro", value: (row) => row.label },
  ];

  return (
    <>
      {blocked && (
        <div role="alert" className="mb-4 flex flex-wrap items-center gap-3 rounded-[14px] border border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_8%,transparent)] px-4 py-3 text-[13px]">
          <TriangleAlert size={17} className="flex-none text-warn" />
          <span className="min-w-0 flex-1">
            <b className="block font-semibold">{blocked.message}</b>
            <span className="text-fg-3">{blocked.parent ? `«${blocked.row.label}» depende de un registro que también está en la papelera.` : `No pudimos restaurar «${blocked.row.label}».`}</span>
          </span>
          {blocked.parent?.restorable && (
            <Button size="sm" variant="secondary" disabled={pending} icon={<RotateCcw size={14} />} onClick={() => restore(blocked.parent!.table, blocked.parent!.id, blocked.parent!.label)}>
              Restaurar {blocked.parent.label}
            </Button>
          )}
          <Button size="sm" variant="ghost" onClick={() => setBlocked(null)}>Cerrar</Button>
        </div>
      )}
      <DataTable
        screen="admin-papelera"
        rows={rows}
        columns={columns}
        getKey={(row) => `${row.table}:${row.id}`}
        rowData={(row) => ({ "data-table": row.table, "data-id": row.id })}
        entityLabel="registros"
        searchText={(row) => `${row.label} ${row.module} ${row.deleted_by ?? ""}`}
        searchPlaceholder="Buscar registro, módulo o persona"
        filters={filters}
        sorts={sorts}
        emptyTitle="La papelera está vacía"
      />
      <p className="mt-3 flex items-center gap-1.5 text-[12px] text-fg-3"><Trash2 size={13} />Lo borrado se queda aquí hasta que lo restaures. Los respaldos también lo incluyen.</p>
      <TrashRecordPanel
        item={viewing}
        onClose={() => setViewing(null)}
        onRestore={(item) => {
          setViewing(null);
          restore(item.table, item.id, item.label, item);
        }}
      />
    </>
  );
}
