import { DatabaseBackup, FolderOutput } from "lucide-react";
import Link from "next/link";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { TintCardTitle } from "@/components/ui/Tinted";
import { formatDateTime } from "@/lib/format";
import { formatBytes, type TenantDetail } from "@/lib/platform";

const STATUS: Record<string, { label: string; tone: "ok" | "warn" | "bad" | "mute" | "t1" }> = {
  en_cola: { label: "En cola", tone: "t1" },
  procesando: { label: "Procesando", tone: "warn" },
  disponible: { label: "Lista", tone: "ok" },
  fallido: { label: "Falló", tone: "bad" },
  vencido: { label: "Vencida", tone: "mute" },
};

export function TenantBackupCard({ tenant }: { tenant: TenantDetail }) {
  const { last, last_ok: ok } = tenant.backup;
  const status = last ? (STATUS[last.status] ?? { label: last.status, tone: "mute" as const }) : null;

  return (
    <div data-testid="tenant-backup" className="mt-5">
    <Card>
      <TintCardTitle icon={DatabaseBackup} title="Último respaldo propio" aside={status ? <Badge tone={status.tone}>{status.label}</Badge> : "Nunca"} />
      {last ? (
        <FieldList
          fields={[
            { label: "Pedido", value: formatDateTime(last.created_at, false) },
            { label: "Última copia lista", value: ok?.finished_at ? `${formatDateTime(ok.finished_at, false)}${ok.size_bytes ? ` · ${formatBytes(ok.size_bytes)}` : ""}` : "Ninguna" },
          ]}
        />
      ) : (
        <p className="text-[13.5px] text-fg-3">La agencia todavía no descargó ningún respaldo de sus datos.</p>
      )}
      <Link href={`/plataforma/respaldos/copias?agencia=${encodeURIComponent(tenant.code)}`} className="mt-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-[var(--tint)] hover:underline" data-testid="tenant-backup-extractions">
        <FolderOutput size={14} />
        Extracciones desde las copias de la plataforma
      </Link>
    </Card>
    </div>
  );
}
