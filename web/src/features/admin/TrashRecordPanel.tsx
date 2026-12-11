"use client";

import { LoaderCircle, RotateCcw, Trash2 } from "lucide-react";
import { useEffect, useState } from "react";
import { viewTrashRecord } from "@/app/(backoffice)/admin/respaldos/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { FieldList } from "@/components/ui/Details";
import { SidePanel } from "@/components/ui/SidePanel";
import type { TrashItem, TrashRecord, TrashRecordField } from "@/lib/backups";
import { formatDate, formatDateTime } from "@/lib/format";

const show = (field: TrashRecordField) => (field.value === "" ? "—" : field.kind === "date" ? formatDate(field.value) : field.kind === "datetime" ? formatDateTime(field.value) : field.value);

export function TrashRecordPanel({ item, onClose, onRestore }: { item: TrashItem | null; onClose: () => void; onRestore: (item: TrashItem) => void }) {
  const [state, setState] = useState<{ key: string; record: TrashRecord | null; message: string | null } | null>(null);
  const key = item ? `${item.table}:${item.id}` : null;

  useEffect(() => {
    if (!item) return;
    let alive = true;
    viewTrashRecord(item.table, item.id).then((result) => {
      if (alive) setState({ key: `${item.table}:${item.id}`, ...result });
    });
    return () => {
      alive = false;
    };
  }, [item]);

  const loaded = state && state.key === key ? state : null;

  return (
    <SidePanel
      open={item !== null}
      onOpenChange={(open) => !open && onClose()}
      title={item?.label ?? ""}
      description={item ? `${item.module} · solo lectura` : undefined}
      size="medium"
      headerExtra={
        <Badge tone="warn" dot={false}>
          <Trash2 size={12} className="mr-1 inline" />
          En la papelera
        </Badge>
      }
      footer={
        item?.can_restore ? (
          <Button variant="primary" icon={<RotateCcw size={15} />} onClick={() => onRestore(item)} data-testid="trash-view-restore">
            Restaurar
          </Button>
        ) : undefined
      }
    >
      {!loaded ? (
        <p className="flex items-center gap-2 text-[13px] text-fg-3">
          <LoaderCircle size={15} className="animate-spin" />
          Cargando el registro…
        </p>
      ) : loaded.record ? (
        <div data-testid="trash-record" className="flex flex-col gap-4">
          <p className="rounded-[12px] bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">
            Borrado el {formatDateTime(loaded.record.deleted_at)}
            {loaded.record.deleted_by ? ` por ${loaded.record.deleted_by}` : ""}. Así quedó al borrarse; para editarlo, restáuralo primero.
          </p>
          <FieldList fields={loaded.record.fields.map((field) => ({ label: field.label, value: show(field) }))} />
        </div>
      ) : (
        <p className="text-[13px] text-bad">{loaded.message}</p>
      )}
    </SidePanel>
  );
}
