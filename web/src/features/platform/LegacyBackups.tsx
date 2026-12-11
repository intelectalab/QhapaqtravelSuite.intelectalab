import { Archive, Lock } from "lucide-react";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { TintCardTitle } from "@/components/ui/Tinted";
import { formatDateTime } from "@/lib/format";
import { formatBytes, type LegacyBackup } from "@/lib/platform";

export function LegacyBackupsCard({ items }: { items: LegacyBackup[] }) {
  if (items.length === 0) return null;
  return (
    <div className="mt-5" data-testid="legacy-backups">
      <Card>
        <TintCardTitle
          icon={Archive}
          title="Copias heredadas"
          aside={
            <span className="flex items-center gap-2">
              <Badge tone="mute" dot={false}>{items.length === 1 ? "1 archivo" : `${items.length} archivos`}</Badge>
              <InfoTip>
                Volcados .sql.gz que dejó el script de actualización antes de que existieran los respaldos de la consola. Se muestran en modo consulta: no se descargan ni se restauran desde aquí. Si alguna vez hace falta una, se restaura en el servidor con el procedimiento del manual de respaldos.
              </InfoTip>
            </span>
          }
        />
        <ul className="flex flex-col">
          {items.map((item) => (
            <li key={item.name} className="flex flex-wrap items-center gap-3 border-t border-line-2 py-2.5 text-[13px] first:border-t-0">
              <Lock size={14} className="flex-none text-fg-3" />
              <span className="min-w-0 flex-1">
                <b className="block truncate font-mono text-[12.5px] font-semibold">{item.name}</b>
                <span className="block truncate text-[11.5px] text-fg-3">{item.host_path}</span>
              </span>
              <span className="font-mono text-[12.5px] text-fg-2">{formatBytes(item.size_bytes)}</span>
              <span className="w-[150px] text-right text-[12.5px] text-fg-3">{formatDateTime(item.modified_at, false)}</span>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  );
}
