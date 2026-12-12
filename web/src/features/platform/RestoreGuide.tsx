import { DatabaseBackup, KeyRound, LifeBuoy, PlayCircle, ShieldAlert, Terminal } from "lucide-react";
import { ProductText } from "@/components/shell/BrandMark";
import { Card } from "@/components/ui/Card";
import { SOFT_TINT, TintCardTitle } from "@/components/ui/Tinted";
import { cn } from "@/lib/cn";
import { formatDateTime } from "@/lib/format";
import type { PitrState } from "@/lib/platformBackups";

const STEPS = [
  { icon: Terminal, title: "Entra al servidor", detail: "Con tu acceso SSH, ve a la carpeta de {producto}. La restauración real no se hace desde la consola." },
  { icon: DatabaseBackup, title: "Elige el punto", detail: "Una copia diaria por su archivo, o un minuto exacto con la copia continua." },
  { icon: ShieldAlert, title: "Confirma", detail: "El script pide escribir RESTAURAR. Antes de tocar nada guarda una copia del estado actual." },
  { icon: PlayCircle, title: "Espera y revisa", detail: "Detiene la app, restaura, la levanta y deja la restauración registrada en esta pantalla." },
];

export function RestoreGuide({ pitr }: { pitr: PitrState }) {
  return (
    <Card className="mt-5">
      <TintCardTitle icon={LifeBuoy} title="Restaurar la plataforma" aside="Solo en el servidor" />
      <ol className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
        {STEPS.map((step, index) => {
          const Icon = step.icon;
          return (
            <li key={step.title} className={cn("lift group relative rounded-tile px-4 py-3.5", SOFT_TINT)}>
              <span className="mb-2 flex items-center gap-2 text-[13px] font-semibold text-[var(--tint)]">
                <span className="grid h-7 w-7 place-items-center rounded-full bg-[var(--tint)] text-[12px] font-bold text-white">{index + 1}</span>
                <Icon size={15} className="transition-transform duration-300 group-hover:-rotate-12 group-hover:scale-125" />
                {step.title}
              </span>
              <p className="text-[12.5px] text-fg-2">
                <ProductText text={step.detail} />
              </p>
            </li>
          );
        })}
      </ol>
      <div className="mt-4 grid gap-3 lg:grid-cols-2">
        <Command label="Desde una copia diaria" command="sudo deploy/restaurar.sh diaria /var/backups/kipucontrol/plataforma/kipucontrol-diaria-AAAAMMDD-HHMMSS.tar.age" />
        <Command label={pitr.recoverable_from ? `A un minuto exacto · desde el ${formatDateTime(pitr.recoverable_from)}` : "A un minuto exacto"} command={'sudo deploy/restaurar.sh pitr "2026-12-08 10:30"'} />
      </div>
      <p className="mt-3 flex items-center gap-1.5 text-[12px] text-fg-3">
        <KeyRound size={13} />
        Si la copia está cifrada, el script pide la clave privada. Los pasos completos están en deploy/LEEME.md.
      </p>
    </Card>
  );
}

function Command({ label, command }: { label: string; command: string }) {
  return (
    <div className="min-w-0 rounded-[12px] border border-line-2 bg-surface-2 px-3.5 py-3">
      <p className="mb-1.5 text-[12px] font-medium text-fg-3">{label}</p>
      <code className="block overflow-x-auto whitespace-nowrap font-mono text-[12.5px]">{command}</code>
    </div>
  );
}
