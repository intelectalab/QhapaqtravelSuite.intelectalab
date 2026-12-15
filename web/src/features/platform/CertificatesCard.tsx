"use client";

import { CircleAlert, Globe, LockKeyhole, Pencil, PlugZap, ShieldCheck } from "lucide-react";
import { useState } from "react";
import { saveCertificates, testCertificates } from "@/app/plataforma/(consola)/integraciones/certificados/actions";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { InfoTip } from "@/components/ui/InfoTip";
import { SelectField } from "@/components/ui/SelectField";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { DIRECTORY_LABELS, WILDCARD_LABELS, type CertificateDirectory, type CertificatesOverview, type WildcardMode } from "@/lib/certificates";
import { formatDate, formatDateTime } from "@/lib/format";
import type { Tone } from "@/lib/tone";
import { ConsoleAction } from "./ConsoleAction";

const ALERT_OPTIONS = [7, 14, 21, 30, 45, 60].map((days) => ({ value: String(days), label: `${days} días antes` }));

function issuerState(data: CertificatesOverview): { label: string; tone: Tone } {
  if (!data.real) return { label: data.enforced ? "Sin configurar" : "Simulado", tone: "warn" };
  if (data.test_ok === false) return { label: "Con fallas", tone: "bad" };
  if (data.test_ok === true) return { label: "Conectado", tone: "ok" };
  return { label: "Sin probar", tone: "mute" };
}

function wildcardState(data: CertificatesOverview): { label: string; tone: Tone } {
  const wildcard = data.wildcard;
  if (wildcard.checked_at === null) return { label: "Sin revisar", tone: "mute" };
  if (!wildcard.ok) return { label: "No responde", tone: "bad" };
  if (wildcard.days_left !== null && wildcard.days_left <= data.settings.alert_days) return { label: `Vence en ${wildcard.days_left} días`, tone: "warn" };
  return { label: "Vigente", tone: "ok" };
}

function SettingsFields({ data }: { data: CertificatesOverview }) {
  const [directory, setDirectory] = useState<CertificateDirectory>(data.settings.directory);
  const [mode, setMode] = useState<WildcardMode>(data.settings.wildcard_mode);
  return (
    <>
      <input type="hidden" name="lock_version" value={data.lock_version} />
      <SelectField label="Emisor" name="directory" value={directory} onChange={(value) => setDirectory(value as CertificateDirectory)} options={Object.entries(DIRECTORY_LABELS).map(([value, label]) => ({ value, label }))} hint="Let's Encrypt es gratuito. Usa el de pruebas solo para ensayar: sus certificados no son de confianza en los navegadores." />
      {directory === "otro" && <TextField label="Dirección del emisor (ACME)" name="directory_url" defaultValue={data.settings.directory_url} placeholder="https://acme.ejemplo.com/directory" required hint="La dirección del directorio ACME que te dio el emisor." />}
      <TextField label="Correo de la cuenta del emisor" name="email" type="email" defaultValue={data.settings.email} required placeholder="ssl@tudominio.com" hint="El emisor escribe aquí si un certificado está por vencer o cambian sus condiciones." />
      <SelectField label="Avisar antes de vencer" name="alert_days" defaultValue={String(data.settings.alert_days)} options={ALERT_OPTIONS} hint="Cuántos días antes del vencimiento aparece el aviso en la consola." />
      <SelectField label="Renovación del comodín" name="wildcard_mode" value={mode} onChange={(value) => setMode(value as WildcardMode)} options={Object.entries(WILDCARD_LABELS).map(([value, label]) => ({ value, label }))} hint={`El certificado *.${data.platform_domain} se renueva en el servidor con el script del despliegue.`} />
      {mode === "dns_api" ? (
        <TextField label="Proveedor del DNS" name="wildcard_provider" defaultValue={data.settings.wildcard_provider} placeholder="cloudflare" hint="El que guarda la zona del dominio de la plataforma y tiene la API configurada en el servidor." />
      ) : (
        <TextField label="Responsable de la renovación" name="wildcard_owner" defaultValue={data.settings.wildcard_owner} required placeholder="Nombre de quien renueva" hint="A quién le toca crear el registro TXT cada vez que el aviso aparezca." />
      )}
    </>
  );
}

function Counts({ counts }: { counts: CertificatesOverview["counts"] }) {
  const items: { label: string; value: number; tone: string; info: string }[] = [
    { label: "Con certificado", value: counts.issued, tone: "var(--ok)", info: "Dominios propios verificados con su certificado emitido." },
    { label: "Esperando DNS", value: counts.waiting, tone: "var(--warn)", info: "La agencia aún no crea los registros o están en revisión." },
    { label: "Certificado fallido", value: counts.failed, tone: "var(--bad)", info: "Verificados, pero el emisor no entregó el certificado." },
  ];
  const total = Math.max(counts.total, 1);
  return (
    <ul className="grid gap-2.5">
      {items.map((item) => (
        <li key={item.label} className="group">
          <div className="mb-1 flex items-center justify-between text-[12.5px]">
            <span className="flex items-center gap-1 text-fg-2">
              {item.label}
              <InfoTip label={item.label}>{item.info}</InfoTip>
            </span>
            <b className="tabular-nums">{item.value}</b>
          </div>
          <span className="block h-1.5 overflow-hidden rounded-full bg-surface-2">
            <span className="block h-full rounded-full transition-[width] duration-700 group-hover:opacity-80" style={{ width: `${(item.value / total) * 100}%`, background: item.tone }} />
          </span>
        </li>
      ))}
    </ul>
  );
}

export function CertificatesCard({ data }: { data: CertificatesOverview }) {
  const issuer = issuerState(data);
  const wildcard = wildcardState(data);
  const directoryLabel = DIRECTORY_LABELS[data.settings.directory];

  return (
    <div className="grid gap-5 xl:grid-cols-2">
      <Card className="lift">
        <TintCardTitle
          icon={LockKeyhole}
          title="Emisor de certificados"
          aside={
            <span className="flex gap-1.5">
              {data.real && <ConsoleAction id="certificates-test" label="Probar" icon={<PlugZap size={15} />} size="sm" title="Probar el emisor" description="Consultamos el directorio del emisor y revisamos que el servidor pueda escribir los desafíos y los certificados. Queda en la auditoría." submitLabel="Probar" action={testCertificates} />}
              <ConsoleAction id="certificates-edit" label="Editar" icon={<Pencil size={15} />} rowTone="edit" title="Ajustes de certificados" description="Cada cambio queda en la auditoría." submitLabel="Guardar cambios" action={saveCertificates}>
                <SettingsFields data={data} />
              </ConsoleAction>
            </span>
          }
        />
        <FieldList
          fields={[
            { label: "Estado", value: <Badge tone={issuer.tone}>{issuer.label}</Badge> },
            { label: "Emisor", value: data.real ? directoryLabel : "Simulador de pruebas" },
            { label: "Correo de la cuenta", value: data.settings.email || "Sin configurar" },
            { label: "Cuenta en el emisor", value: data.account_registered ? "Registrada" : "Se registra con el primer certificado" },
            { label: "Aviso de vencimiento", value: `${data.settings.alert_days} días antes` },
            { label: "Última prueba", value: data.tested_at ? `${formatDateTime(data.tested_at)} · ${data.test_message ?? ""}` : "Nunca" },
          ]}
        />
        {!data.real && <p className="mt-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">{data.enforced ? "Los dominios propios están detenidos hasta activar el emisor real en el servidor (DOMAIN_PROVISIONER=acme)." : "En este entorno los certificados se simulan; nada se pide a un emisor real."}</p>}
      </Card>

      <Card className="lift">
        <TintCardTitle icon={ShieldCheck} title={`Comodín ${data.wildcard.host}`} />
        <FieldList
          fields={[
            { label: "Estado", value: <Badge tone={wildcard.tone}>{wildcard.label}</Badge> },
            { label: "Vence", value: data.wildcard.expires_at ? formatDate(data.wildcard.expires_at) : "—" },
            { label: "Renovación", value: WILDCARD_LABELS[data.wildcard.mode] + (data.wildcard.mode === "dns_api" ? (data.wildcard.provider ? ` · ${data.wildcard.provider}` : "") : data.wildcard.owner ? ` · ${data.wildcard.owner}` : " · sin responsable") },
            { label: "Revisado", value: data.wildcard.checked_at ? `${formatDateTime(data.wildcard.checked_at)} en ${data.wildcard.probe_host ?? "—"}` : "La tarea diaria aún no corre" },
          ]}
        />
        {data.wildcard.error && <p className="mt-3 flex gap-1.5 rounded-xl bg-[color-mix(in_srgb,var(--bad)_8%,var(--surface))] px-3.5 py-2.5 text-[12.5px] text-bad"><CircleAlert size={14} className="mt-px flex-none" />{data.wildcard.error}</p>}
      </Card>

      <Card className="lift">
        <TintCardTitle icon={Globe} title="Dominios propios de las agencias" />
        <Counts counts={data.counts} />
        <FieldList
          fields={[
            { label: "Las agencias apuntan a", value: <span className="font-mono text-[12.5px]">{data.public_ip ? `${data.cname_target} · A ${data.public_ip}` : data.cname_target}</span> },
            { label: "Subdominios reservados", value: <span className="text-[12.5px]">{data.reserved.join(", ")}</span> },
          ]}
        />
      </Card>

      <Card className="lift">
        <TintCardTitle icon={CircleAlert} title="Requieren atención" />
        {data.attention.length === 0 ? (
          <p className="rounded-xl border border-dashed border-line px-4 py-8 text-center text-[13px] text-fg-2">Ningún certificado falló ni vence en los próximos {data.settings.alert_days} días.</p>
        ) : (
          <ul className="grid gap-2">
            {data.attention.map((row) => (
              <li key={row.id} className="rounded-xl border border-line-2 p-3 transition hover:border-line hover:bg-surface-2">
                <div className="flex items-start justify-between gap-2">
                  <span className="min-w-0">
                    <b className="block truncate font-mono text-[13px]">{row.host}</b>
                    <span className="text-[12px] text-fg-3">{row.tenant}</span>
                  </span>
                  <Badge tone={row.ssl_status === "error" ? "bad" : "warn"}>{row.ssl_status === "error" ? "Falló" : `Vence ${row.ssl_expires_at ? formatDate(row.ssl_expires_at) : ""}`}</Badge>
                </div>
                {row.last_error && <p className="mt-1.5 text-[12px] text-fg-2">{row.last_error}</p>}
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  );
}
