"use client";

import { Archive, CloudUpload, HardDrive, LoaderCircle, Plug, Server, Settings2, TriangleAlert } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { saveBackupDestination, saveBackupRetention, testBackupDestination } from "@/app/plataforma/(consola)/respaldos/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { FieldList } from "@/components/ui/Details";
import { FieldError } from "@/components/ui/FieldError";
import { PanelAction } from "@/components/ui/PanelAction";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { SOFT_TINT, TintCardTitle } from "@/components/ui/Tinted";
import { toast } from "@/components/ui/Toast";
import { cn } from "@/lib/cn";
import { formatDateTime } from "@/lib/format";
import { type BackupRetention, DESTINATION_LABEL, type DestinationOverview, type DestinationType } from "@/lib/platformBackups";
import type { ConsoleResult } from "@/lib/server/platformConsole";
import { BackupKeys } from "./BackupKeys";

const initial: ConsoleResult = { message: null, done: false };

const option = (destination: DestinationOverview, key: string) => {
  const value = destination.options[key];
  return value === null || value === undefined ? "" : String(value);
};

export function BackupDestination({ destination }: { destination: DestinationOverview }) {
  return (
    <>
      <div className="grid gap-5 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)]">
        <DestinationCard destination={destination} />
        <BackupKeys keys={destination.keys} />
      </div>
      <RetentionCard retention={destination.retention} remote={destination.configured} />
    </>
  );
}

function DestinationCard({ destination }: { destination: DestinationOverview }) {
  const fields =
    destination.type === "sftp"
      ? [
          { label: "Servidor", value: `${option(destination, "host")}:${option(destination, "port") || "22"}` },
          { label: "Usuario", value: option(destination, "username") },
          { label: "Carpeta", value: option(destination, "path") || "/" },
          { label: "Acceso", value: destination.options.private_key_set ? "Clave SSH" : destination.options.password_set ? "Contraseña" : "Sin credencial" },
        ]
      : destination.type === "s3"
        ? [
            { label: "Endpoint", value: option(destination, "endpoint") },
            { label: "Bucket", value: option(destination, "bucket") },
            { label: "Región", value: option(destination, "region") || "—" },
            { label: "Clave secreta", value: String(destination.options.secret_key_hint ?? "Sin clave") },
          ]
        : destination.type === "fake"
          ? [{ label: "Nombre", value: option(destination, "label") || "Destino de prueba" }]
          : [];

  return (
    <Card>
      <TintCardTitle icon={CloudUpload} title="Destino externo" aside={DESTINATION_LABEL[destination.type]} />
      {destination.configured ? (
        <FieldList fields={fields} />
      ) : (
        <p className="mb-3 flex items-start gap-2 rounded-[11px] border border-bad/25 bg-bad/[0.07] px-3 py-2.5 text-[13px] text-bad">
          <TriangleAlert size={16} className="mt-px flex-none" />
          Las copias se guardan solo en este servidor. Si el servidor se pierde, se pierden con él. Configura un servidor SFTP o un almacenamiento S3 de otro proveedor.
        </p>
      )}
      {destination.type === "sftp" && !destination.pitr_remote && (
        <p className="mt-3 flex items-start gap-2 rounded-[11px] border border-warn/30 bg-warn/[0.08] px-3 py-2.5 text-[12.5px]" data-testid="backup-pitr-local-only">
          <TriangleAlert size={15} className="mt-px flex-none text-warn" />
          Con usuario y contraseña SFTP, la copia continua se queda solo en el servidor: pgBackRest necesita una clave SSH. Las copias diarias sí salen.
        </p>
      )}
      {destination.last_test && (
        <p className={cn("mt-3 rounded-[11px] px-3 py-2 text-[12.5px]", SOFT_TINT)}>
          <Badge tone={destination.last_test.ok ? "ok" : "bad"}>{destination.last_test.ok ? "Conexión correcta" : "Sin conexión"}</Badge>
          <span className="ml-2 text-fg-2">{destination.last_test.message} · {formatDateTime(destination.last_test.at, false)}</span>
        </p>
      )}
      <div className="mt-4 flex flex-wrap gap-2">
        <DestinationForm destination={destination} />
        {destination.configured && <TestButton />}
      </div>
    </Card>
  );
}

function DestinationForm({ destination }: { destination: DestinationOverview }) {
  const [type, setType] = useState<DestinationType>(destination.type);
  const same = type === destination.type;
  const options = [
    { value: "none", label: "Ninguno" },
    { value: "sftp", label: "Servidor SFTP" },
    { value: "s3", label: "Almacenamiento S3" },
    ...(destination.fake_allowed ? [{ value: "fake", label: "Destino de prueba" }] : []),
  ];
  const keep = (secret: string) => (same && destination.options[`${secret}_set`] ? "Déjalo vacío para conservar el actual." : undefined);

  return (
    <PanelAction<ConsoleResult>
      label={destination.configured ? "Cambiar destino" : "Configurar destino"}
      icon={<Settings2 size={15} />}
      variant={destination.configured ? "secondary" : "primary"}
      size="sm"
      formId="backup-destination"
      title="Destino externo"
      description="Adónde salen las copias diarias y la copia continua. Las claves se guardan cifradas y nunca se vuelven a mostrar."
      submitLabel="Guardar destino"
      action={saveBackupDestination}
      initial={initial}
      successToast="Destino guardado. Prueba la conexión para confirmar que funciona."
      testId="backup-destination"
    >
      {(state) => (
        <div className="flex flex-col gap-4">
          <ChoiceGroup label="Tipo de destino" name="type" columns={2} options={options} defaultValue={destination.type} onChange={(value) => setType(value as DestinationType)} />
          {type === "sftp" && (
            <>
              <div className="grid grid-cols-[minmax(0,1fr)_110px] gap-3">
                <TextField label="Servidor" name="host" defaultValue={same ? option(destination, "host") : ""} placeholder="respaldos.miempresa.com" />
                <TextField label="Puerto" name="port" type="number" defaultValue={same ? option(destination, "port") || "22" : "22"} />
              </div>
              <TextField label="Usuario" name="username" defaultValue={same ? option(destination, "username") : ""} />
              <TextField label="Carpeta" name="path" defaultValue={same ? option(destination, "path") : ""} placeholder="/copias/kipucontrol" />
              <TextArea label="Clave SSH privada" name="private_key" rows={4} hint={keep("private_key") ?? "Recomendada: con clave SSH también sale la copia continua."} placeholder="-----BEGIN OPENSSH PRIVATE KEY-----" />
              <TextField label="Contraseña" name="password" type="password" revealable autoComplete="new-password" hint={keep("password") ?? "Solo si el servidor no acepta claves SSH. Con contraseña, la copia continua queda en este servidor."} />
            </>
          )}
          {type === "s3" && (
            <>
              <TextField label="Endpoint" name="endpoint" defaultValue={same ? option(destination, "endpoint") : ""} placeholder="https://s3.us-west-004.backblazeb2.com" />
              <div className="grid grid-cols-2 gap-3">
                <TextField label="Bucket" name="bucket" defaultValue={same ? option(destination, "bucket") : ""} />
                <TextField label="Región" name="region" defaultValue={same ? option(destination, "region") : ""} placeholder="us-west-004" />
              </div>
              <TextField label="Clave de acceso" name="access_key" defaultValue={same ? option(destination, "access_key") : ""} />
              <TextField label="Clave secreta" name="secret_key" type="password" revealable autoComplete="new-password" hint={keep("secret_key")} />
              <TextField label="Prefijo" name="prefix" defaultValue={same ? option(destination, "prefix") : ""} placeholder="kipucontrol" hint="Carpeta dentro del bucket." />
            </>
          )}
          {type === "fake" && <TextField label="Nombre" name="label" defaultValue={same ? option(destination, "label") : ""} hint="Solo en desarrollo: guarda las copias en memoria." />}
          {type === "none" && <p className="text-[13px] text-fg-2">Las copias se quedarán solo en este servidor y la consola mostrará el aviso fijo.</p>}
          <FieldError message={state.message} />
        </div>
      )}
    </PanelAction>
  );
}

function TestButton() {
  const router = useRouter();
  const [pending, start] = useTransition();
  const [message, setMessage] = useState<string | null>(null);
  const run = () =>
    start(async () => {
      const result = await testBackupDestination();
      setMessage(result.ok ? null : result.message);
      if (result.ok) toast(result.message ?? "Conexión correcta.", "ok");
      router.refresh();
    });
  return (
    <span className="flex flex-col gap-1">
      <Button size="sm" onClick={run} disabled={pending} data-testid="backup-destination-test" icon={pending ? <LoaderCircle size={15} className="animate-spin" /> : <Plug size={15} />}>
        Probar conexión
      </Button>
      <FieldError message={message} />
    </span>
  );
}

const RETENTION: { key: keyof BackupRetention; label: string; unit: string; icon: typeof Server; min: number; max: number; remote: boolean }[] = [
  { key: "daily_local", label: "Diarias en el servidor", unit: "copias", icon: HardDrive, min: 3, max: 60, remote: false },
  { key: "daily_remote", label: "Diarias en el destino externo", unit: "copias", icon: CloudUpload, min: 7, max: 365, remote: true },
  { key: "pitr_full_local", label: "Continuas completas en el servidor", unit: "semanas", icon: Server, min: 1, max: 8, remote: false },
  { key: "pitr_full_remote", label: "Continuas completas en el destino", unit: "semanas", icon: Archive, min: 1, max: 52, remote: true },
];

function RetentionCard({ retention, remote }: { retention: BackupRetention; remote: boolean }) {
  return (
    <Card className="mt-5">
      <TintCardTitle icon={Archive} title="Cuántas copias se guardan" aside={<RetentionForm retention={retention} />} />
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {RETENTION.map((item) => {
          const Icon = item.icon;
          const value = retention[item.key];
          return (
            <div key={item.key} className={cn("lift group rounded-tile px-4 py-3.5", SOFT_TINT, item.remote && !remote && "opacity-55")} data-testid={`backup-retention:${item.key}`}>
              <p className="flex items-center gap-1.5 text-[12.5px] font-semibold text-[var(--tint)]">
                <Icon size={15} className="transition-transform duration-300 group-hover:-rotate-12 group-hover:scale-125" />
                {item.label}
              </p>
              <p className="mt-1 text-[22px] font-bold tracking-tight">
                {value} <span className="text-[13px] font-medium text-fg-3">{item.unit}</span>
              </p>
              <span className="mt-2 block h-1.5 overflow-hidden rounded-full bg-[color-mix(in_srgb,var(--tint)_14%,transparent)]">
                <span className="block h-full rounded-full bg-[var(--tint)] transition-[width] duration-500" style={{ width: `${Math.max(6, (value / item.max) * 100)}%` }} />
              </span>
              {item.remote && !remote && <p className="mt-1.5 text-[11.5px] text-fg-3">Se aplica cuando haya destino externo.</p>}
            </div>
          );
        })}
      </div>
    </Card>
  );
}

function RetentionForm({ retention }: { retention: BackupRetention }) {
  return (
    <PanelAction<ConsoleResult>
      label="Ajustar"
      icon={<Settings2 size={15} />}
      size="sm"
      variant="ghost"
      formId="backup-retention"
      title="Cuántas copias se guardan"
      description="Las más antiguas se borran solas cuando se pasa del número. La copia continua guarda una completa por semana."
      submitLabel="Guardar"
      action={saveBackupRetention}
      initial={initial}
      successToast="Retención guardada."
      testId="backup-retention"
    >
      {(state) => (
        <div className="flex flex-col gap-4">
          {RETENTION.map((item) => (
            <TextField key={item.key} label={item.label} name={item.key} type="number" min={item.min} max={item.max} defaultValue={String(retention[item.key])} hint={`De ${item.min} a ${item.max} ${item.unit}.`} />
          ))}
          <FieldError message={state.message} />
        </div>
      )}
    </PanelAction>
  );
}
