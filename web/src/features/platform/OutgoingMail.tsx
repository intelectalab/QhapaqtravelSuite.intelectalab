"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { AtSign, KeyRound, Lock, Send, Server } from "lucide-react";
import { useRef, useState, useTransition } from "react";
import { saveOutgoingMail, sendOutgoingMailTest } from "@/app/plataforma/(consola)/configuracion/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { FieldList } from "@/components/ui/Details";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { ADMIN_INITIAL, type AdminActionState } from "@/lib/admin";
import { formatDateTime } from "@/lib/format";
import type { MailEncryption, OutgoingMailProvider, OutgoingMailProviderOption, OutgoingMailSummary } from "@/lib/platform";
import type { Tone } from "@/lib/tone";

const STATUS: Record<OutgoingMailSummary["status"], { label: string; tone: Tone }> = {
  activa: { label: "Activo", tone: "ok" },
  incompleta: { label: "Faltan datos", tone: "warn" },
  apagada: { label: "Apagado", tone: "mute" },
};

const ENCRYPTION: Record<MailEncryption, { label: string; port: number; hint: string }> = {
  ssl: { label: "SSL", port: 465, hint: "Conexión cifrada desde el inicio. Es lo habitual en cPanel." },
  tls: { label: "STARTTLS", port: 587, hint: "Empieza sin cifrar y se cifra antes de enviar la contraseña." },
  none: { label: "Sin cifrado", port: 25, hint: "Solo para servidores internos. La contraseña viaja sin protección." },
};

const OWN_COPY = { userPlaceholder: "avisos@tudominio.com", userHint: "Casi siempre es la dirección completa del buzón.", passwordPlaceholder: "La contraseña del buzón", fromHint: "Debe ser el mismo buzón o uno que el servidor permita." };

const PRESET_COPY = { userPlaceholder: "El usuario de la credencial SMTP", userHint: "Lo muestra el servicio al crear la credencial SMTP. Suele ser el correo con el que abriste la cuenta.", passwordPlaceholder: "La contraseña de la credencial SMTP", fromHint: "Debe ser de un dominio verificado en el servicio; si no, el correo no sale." };

const OPTIONS = (Object.keys(ENCRYPTION) as MailEncryption[]).map((value) => ({ value, label: `${ENCRYPTION[value].label} · puerto ${ENCRYPTION[value].port}`, hint: ENCRYPTION[value].hint }));

function ManualServerFields({ mail, enabled }: { mail: OutgoingMailSummary; enabled: boolean }) {
  const [encryption, setEncryption] = useState<MailEncryption>(mail.encryption);
  const [port, setPort] = useState(mail.port === null ? String(ENCRYPTION[mail.encryption].port) : String(mail.port));
  const choose = (next: string) => {
    const value = next as MailEncryption;
    if (Object.values(ENCRYPTION).some((option) => String(option.port) === port)) setPort(String(ENCRYPTION[value].port));
    setEncryption(value);
  };

  return (
    <>
      <TextField label="Servidor de salida" name="host" required={enabled} defaultValue={mail.host} maxLength={190} autoComplete="off" spellCheck={false} placeholder="mail.tudominio.com" icon={<Server size={17} />} hint="En cPanel: Cuentas de correo → Conectar dispositivos → servidor saliente." />
      <div className="grid gap-3 sm:grid-cols-[1fr_8rem]">
        <SelectField label="Cifrado" name="encryption" options={OPTIONS} value={encryption} onChange={choose} hint={ENCRYPTION[encryption].hint} />
        <TextField label="Puerto" name="port" type="number" inputMode="numeric" min={1} max={65535} required={enabled} value={port} onChange={(event) => setPort(event.target.value)} />
      </div>
    </>
  );
}

function PresetServerFields({ preset }: { preset: OutgoingMailProviderOption }) {
  const encryption = preset.encryption ?? "tls";

  return (
    <>
      <input type="hidden" name="host" value={preset.host ?? ""} />
      <input type="hidden" name="port" value={String(preset.port ?? ENCRYPTION[encryption].port)} />
      <input type="hidden" name="encryption" value={encryption} />
      <p className="flex items-center gap-2 text-[12.5px] text-fg-3">
        <Server size={15} />
        <span className="font-mono">{`${preset.host}:${preset.port} · ${ENCRYPTION[encryption].label}`}</span>
        <span>ya configurado</span>
      </p>
    </>
  );
}

function OutgoingMailFields({ mail }: { mail: OutgoingMailSummary }) {
  const product = useProduct();
  const [enabled, setEnabled] = useState(mail.enabled);
  const [provider, setProvider] = useState<OutgoingMailProvider>(mail.provider);
  const current = mail.providers.find((option) => option.value === provider) ?? mail.providers[0];
  const preset = current && current.host !== null ? current : null;
  const keepPassword = mail.password_set && mail.provider === provider;
  const copy = preset ? PRESET_COPY : OWN_COPY;

  return (
    <>
      <SwitchField label="Enviar con esta cuenta" name="enabled" checked={enabled} onCheckedChange={setEnabled} hint="Apagado, los correos quedan en el registro del servidor y no salen." />
      <ChoiceGroup label="¿Con qué servicio sale el correo?" name="provider" options={mail.providers.map((option) => ({ value: option.value, label: option.label }))} defaultValue={provider} onChange={(value) => setProvider(value as OutgoingMailProvider)} />
      <p className="-mt-2 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-fg-2" data-testid="outgoing-mail-provider-help">
        <b className="font-semibold text-fg">{current?.label}.</b> {current?.help}
      </p>
      {preset ? <PresetServerFields key={preset.value} preset={preset} /> : <ManualServerFields mail={mail} enabled={enabled} />}
      <TextField key={`user-${provider}`} label="Usuario" name="username" required={enabled} defaultValue={mail.provider === provider ? mail.username : ""} maxLength={190} autoComplete="off" spellCheck={false} placeholder={copy.userPlaceholder} icon={<AtSign size={17} />} hint={copy.userHint} />
      <TextField
        key={`password-${provider}`}
        label="Contraseña"
        name="password"
        type="password"
        revealable
        maxLength={255}
        autoComplete="new-password"
        icon={<Lock size={17} />}
        placeholder={keepPassword ? "Guardada. Déjala vacía para mantenerla." : copy.passwordPlaceholder}
        hint="Se guarda cifrada y no se vuelve a mostrar. Al guardar probamos la conexión con el servidor."
      />
      <div className="grid gap-3 sm:grid-cols-2">
        <TextField label="Remitente" name="from_address" type="email" required={enabled} defaultValue={mail.from_address} maxLength={190} placeholder="avisos@tudominio.com" hint={copy.fromHint} />
        <TextField label="Nombre del remitente" name="from_name" defaultValue={mail.from_name} maxLength={120} placeholder={product.name} />
      </div>
      <InlineTestMail mail={mail} />
      <div className="grid gap-3 border-t border-line-2 pt-4">
        <div>
          <p className="text-[13px] font-semibold text-fg">Acuses de entrega</p>
          <p className="mt-0.5 text-[12.5px] text-fg-2">Con este secreto comprobamos la firma de los avisos de entrega, lectura y rebote del correo. Los acuses push se consultan solos a Expo cada 15 minutos.</p>
        </div>
        <WebhookSecretField label="Secreto del correo (SES)" name="ses_webhook_secret" saved={mail.webhook_secrets.ses} />
      </div>
    </>
  );
}

type TestResult = { ok: boolean; to: string; at: string; message: string | null };

function InlineTestMail({ mail }: { mail: OutgoingMailSummary }) {
  const [to, setTo] = useState(mail.last_test?.to ?? "");
  const [result, setResult] = useState<TestResult | null>(mail.last_test ? { ...mail.last_test, message: null } : null);
  const [pending, startTransition] = useTransition();
  const box = useRef<HTMLDivElement>(null);

  const run = () => {
    const target = to.trim();
    if (pending || target === "") return;
    const owner = box.current?.closest("form");
    const form = owner ? new FormData(owner) : new FormData();
    form.set("to", target);
    startTransition(async () => {
      const state = await sendOutgoingMailTest(ADMIN_INITIAL, form);
      setResult({ ok: state.done, to: target, at: new Date().toISOString(), message: state.message });
    });
  };

  return (
    <div ref={box} className="grid min-w-0 gap-3 rounded-xl border border-line-2 bg-surface-2 p-3.5">
      <div className="min-w-0">
        <p className="text-[13px] font-semibold text-fg">Enviar un correo de prueba</p>
        <p className="mt-0.5 text-[12.5px] text-fg-2">Sale ahora mismo con los datos escritos arriba, aunque todavía no los guardes. Con la contraseña vacía usamos la guardada.</p>
      </div>
      <TextField
        label="Enviar a"
        name="test_to"
        type="email"
        className="min-w-0"
        value={to}
        onChange={(event) => setTo(event.target.value)}
        onKeyDown={(event) => {
          if (event.key !== "Enter") return;
          event.preventDefault();
          run();
        }}
        maxLength={190}
        placeholder="tu@correo.com"
        autoComplete="email"
      />
      <div className="flex min-w-0 items-center justify-between gap-3">
        <p role="status" className={`min-w-0 text-[12.5px] ${result ? (result.ok ? "text-ok" : "text-bad") : "text-fg-3"}`}>
          {result ? (result.ok ? `Última prueba ${formatDateTime(result.at)}: salió bien hacia ${result.to}. Si no aparece, revisa spam.` : result.message ? `No salió: ${result.message}` : `Última prueba ${formatDateTime(result.at)}: falló el envío a ${result.to}.`) : "Todavía no se envió ninguna prueba."}
        </p>
        <Button variant="secondary" size="sm" icon={<Send size={15} />} onClick={run} disabled={pending || to.trim() === ""} className="flex-none">
          {pending ? "Enviando…" : "Enviar prueba"}
        </Button>
      </div>
    </div>
  );
}

function WebhookSecretField({ label, name, saved }: { label: string; name: string; saved: boolean }) {
  return (
    <TextField
      label={label}
      name={name}
      type="password"
      revealable
      minLength={16}
      maxLength={255}
      autoComplete="new-password"
      icon={<KeyRound size={17} />}
      placeholder={saved ? "Guardado. Déjalo vacío para mantenerlo." : "Mínimo 16 caracteres"}
      hint="Se guarda cifrado y no se vuelve a mostrar."
    />
  );
}

function webhookStatus(secrets: OutgoingMailSummary["webhook_secrets"]) {
  return secrets.ses ? "Correo configurado" : "Sin configurar";
}

function TestMail({ mail }: { mail: OutgoingMailSummary }) {
  return (
    <PanelAction<AdminActionState>
      label="Enviar prueba"
      formId="settings-outgoing-mail-test"
      title="Enviar un correo de prueba"
      description="Lo enviamos en este momento con la cuenta guardada. Revisa también la carpeta de spam."
      submitLabel="Enviar prueba"
      action={sendOutgoingMailTest}
      initial={ADMIN_INITIAL}
      trigger={(open) => (
        <Button variant="secondary" size="sm" icon={<Send size={15} />} onClick={open}>
          Enviar prueba
        </Button>
      )}
    >
      {() => <TextField label="Enviar a" name="to" type="email" required defaultValue={mail.last_test?.to ?? ""} maxLength={190} placeholder="tu@correo.com" autoComplete="email" />}
    </PanelAction>
  );
}

export function OutgoingMailCard({ mail, version, index }: { mail: OutgoingMailSummary; version: number; index: number }) {
  const status = STATUS[mail.status];
  const test = mail.last_test;

  return (
    <SectionCard
      index={index}
      icon={Send}
      title="Correo de salida"
      action={
        <EditSection section="outgoing_mail" version={version} action={saveOutgoingMail} title="Correo de salida" description="La cuenta desde la que salen todos los correos de la plataforma: avisos a las agencias, invitaciones, recuperación de acceso, cotizaciones, comprobantes y reportes programados.">
          <OutgoingMailFields mail={mail} />
        </EditSection>
      }
    >
      <FieldList
        fields={[
          { label: "Estado", value: <Badge tone={status.tone}>{status.label}</Badge> },
          { label: "Servicio", value: mail.providers.find((option) => option.value === mail.provider)?.label ?? "—" },
          { label: "Remitente", value: mail.from_address ? (mail.from_name ? `${mail.from_name} · ${mail.from_address}` : mail.from_address) : "—" },
          { label: "Servidor", value: mail.host ? <span className="font-mono text-[12.5px]">{`${mail.host}:${mail.port ?? ENCRYPTION[mail.encryption].port} · ${ENCRYPTION[mail.encryption].label}`}</span> : "—" },
          { label: "Contraseña", value: mail.password_set ? "Guardada" : "Sin configurar" },
          { label: "Conexión probada", value: mail.verified_at ? formatDateTime(mail.verified_at) : "—" },
          { label: "Acuses de entrega", value: webhookStatus(mail.webhook_secrets) },
          ...(mail.redirect ? [{ label: "Desvío de desarrollo", value: mail.redirect.to ? <span>{"Todo llega a "}<span className="font-mono text-[12.5px]">{mail.redirect.to}</span></span> : <span className="text-warn">Sin dirección: los correos se quedan en Mailpit</span> }] : []),
          ...(test ? [{ label: "Última prueba", value: <span className={test.ok ? "text-ok" : "text-bad"}>{`${test.ok ? "Enviada" : "Falló"} a ${test.to} · ${formatDateTime(test.at)}`}</span> }] : []),
        ]}
      />
      {mail.status === "activa" ? (
        <div className="mt-3 flex justify-end">
          <TestMail mail={mail} />
        </div>
      ) : (
        <p className="mt-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">Mientras esté apagado, nada falla: los correos se guardan en el registro del servidor y no salen.</p>
      )}
    </SectionCard>
  );
}
