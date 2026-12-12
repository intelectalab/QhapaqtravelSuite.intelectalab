"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { CloudUpload, DatabaseBackup, FlaskConical, History, LoaderCircle, type LucideIcon } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useState, useTransition, type ReactNode } from "react";
import { runPlatformBackup } from "@/app/plataforma/(consola)/respaldos/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { FieldError } from "@/components/ui/FieldError";
import { InfoTip } from "@/components/ui/InfoTip";
import { ToneScope } from "@/components/ui/Tinted";
import { toast } from "@/components/ui/Toast";
import { formatDateTime } from "@/lib/format";
import { formatBytes } from "@/lib/platform";
import { type CardState, DESTINATION_LABEL, LOCATION_LABEL, type PlatformBackupsOverview, dailyState, destinationState, pitrState, testState } from "@/lib/platformBackups";

const REFRESH_MS = 8000;

const when = (iso: string | null | undefined) => (iso ? formatDateTime(iso, false) : "—");

export function BackupStatus({ data }: { data: PlatformBackupsOverview }) {
  const product = useProduct();
  const { summary } = data;
  const daily = summary.last_ok;
  const pitr = summary.pitr;
  const destination = summary.destination;
  const test = summary.last_test;

  return (
    <section aria-label="Estado de los respaldos" className="grid gap-4 md:grid-cols-2 2xl:grid-cols-4">
      <StateCard
        id="diaria"
        icon={History}
        label="Copia diaria"
        state={dailyState(data)}
        value={daily?.finished_at ? when(daily.finished_at) : "Sin copias"}
        facts={[
          { label: "Tamaño", value: daily?.size_bytes ? formatBytes(daily.size_bytes) : "—" },
          { label: "Dónde está", value: daily ? LOCATION_LABEL[daily.location] : "—" },
        ]}
        info="Registro de copias de la plataforma (platform_backups). Cada madrugada a las 03:00 se copia la base completa y los archivos subidos; el archivo se cifra si hay claves y se envía al destino externo."
      />
      <StateCard
        id="continua"
        icon={DatabaseBackup}
        label="Copia continua"
        state={pitrState(pitr, when)}
        value={pitr.last_archived_at ? when(pitr.last_archived_at) : "Sin envíos"}
        facts={[
          { label: "Se puede volver desde", value: when(pitr.recoverable_from) },
          { label: "Última completa", value: when(pitr.last_full_at) },
        ]}
        info="Estado que escribe pgBackRest cada 5 minutos: último cambio archivado de la base y copias completas disponibles. Con esto se puede volver a cualquier minuto desde la copia completa más antigua."
      />
      <StateCard
        id="destino"
        icon={CloudUpload}
        label="Destino externo"
        state={destinationState(destination, summary.issues)}
        value={DESTINATION_LABEL[destination.type]}
        facts={[
          { label: "Última prueba", value: destination.last_test ? `${destination.last_test.ok ? "Correcta" : "Falló"} · ${when(destination.last_test.at)}` : "Sin probar" },
          { label: "Cifrado", value: destination.keys.configured ? "Con claves age" : "Sin claves" },
        ]}
        info={`Configuración guardada en la consola (pestaña Destino). Las copias diarias salen cifradas con la clave pública; la privada solo la tiene quien la guardó fuera de ${product.name}.`}
      />
      <StateCard
        id="prueba"
        icon={FlaskConical}
        label="Prueba de restauración"
        state={testState(test, summary.issues)}
        value={test ? when(test.finished_at ?? test.started_at) : "Nunca"}
        facts={[
          { label: "Resultado", value: test?.result ? (test.result.ok ? `${test.result.tables_checked ?? 0} tablas idénticas` : `${test.result.differences.length} diferencias`) : "—" },
          { label: "Duración", value: test?.result ? `${Math.round(test.result.duration_s)} s` : "—" },
        ]}
        info="Cada mes, el día 1, una copia diaria se restaura en una base temporal y se compara tabla por tabla con lo que se copió. También se puede lanzar a mano en la pestaña Pruebas."
      />
    </section>
  );
}

function StateCard({ id, icon: Icon, label, state, value, facts, info }: { id: string; icon: LucideIcon; label: string; state: CardState; value: ReactNode; facts: { label: string; value: ReactNode }[]; info: string }) {
  return (
    <ToneScope tone={state.tone}>
      <article data-testid={`backup-card:${id}`} data-tone={state.tone} className="lift group flex h-full animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards] flex-col rounded-card border border-[color-mix(in_srgb,var(--tint)_26%,transparent)] bg-surface p-4 shadow-card">
        <header className="mb-3 flex items-start justify-between gap-2">
          <span className="flex min-w-0 items-center gap-2.5">
            <span className="grid h-10 w-10 flex-none place-items-center rounded-[11px] bg-[color-mix(in_srgb,var(--tint)_13%,var(--surface))] text-[var(--tint)]">
              <Icon size={19} className="transition-transform duration-300 group-hover:-rotate-12 group-hover:scale-110" />
            </span>
            <span className="flex items-center gap-1 text-[13.5px] font-semibold">
              {label}
              <InfoTip label={`De dónde sale: ${label}`} className="h-4 w-4">
                {info}
              </InfoTip>
            </span>
          </span>
          <Badge tone={state.tone}>{state.badge}</Badge>
        </header>
        <p className="mb-3 text-[20px] font-bold leading-tight tracking-tight transition-transform duration-300 group-hover:translate-x-0.5">{value}</p>
        {state.problem && <p className="mb-3 rounded-[10px] bg-[color-mix(in_srgb,var(--tint)_10%,var(--surface))] px-3 py-2 text-[12.5px] font-medium text-[var(--tint)]">{state.problem}</p>}
        <dl className="mt-auto grid grid-cols-2 gap-2 border-t border-line-2 pt-3 text-[12px]">
          {facts.map((fact) => (
            <div key={fact.label} className="min-w-0">
              <dt className="text-fg-3">{fact.label}</dt>
              <dd className="truncate font-medium">{fact.value}</dd>
            </div>
          ))}
        </dl>
      </article>
    </ToneScope>
  );
}

export function RunBackupButton({ busy }: { busy: boolean }) {
  const router = useRouter();
  const [pending, start] = useTransition();
  const [message, setMessage] = useState<string | null>(null);
  useEffect(() => {
    if (!busy) return;
    const timer = window.setInterval(() => router.refresh(), REFRESH_MS);
    return () => window.clearInterval(timer);
  }, [busy, router]);
  const run = () =>
    start(async () => {
      const result = await runPlatformBackup();
      setMessage(result.done ? null : result.message);
      if (result.done) {
        toast("Copia en cola. El estado se actualiza solo cuando termina.", "ok");
        router.refresh();
      }
    });
  return (
    <span className="relative flex items-center gap-1">
      <Button variant="primary" onClick={run} disabled={busy || pending} data-testid="platform-backup-run" icon={pending || busy ? <LoaderCircle size={15} className="animate-spin" /> : <DatabaseBackup size={15} />}>
        Respaldar ahora
      </Button>
      {busy && <InfoTip label="Por qué no está disponible">Ya hay una copia diaria en curso. Cuando termine podrás pedir otra; esta pantalla se actualiza sola.</InfoTip>}
      {message && <span className="absolute right-0 top-full z-10 mt-1.5 w-max max-w-[300px]"><FieldError message={message} /></span>}
    </span>
  );
}
