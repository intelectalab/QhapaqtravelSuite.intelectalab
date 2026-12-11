"use client";

import { BellRing, Building2, Mail, MapPin, Percent, RotateCcw } from "lucide-react";
import { useState } from "react";
import { saveMfaPolicy, savePlatformSettings } from "@/app/plataforma/(consola)/configuracion/actions";
import { FieldList } from "@/components/ui/Details";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { MfaRolesCard } from "@/features/admin/MfaRoles";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import type { PlatformSettingsOverview } from "@/lib/platform";

const days = (list: number[]) => (list.length === 0 ? "—" : list.map((day) => (day === 0 ? "el mismo día" : `${day} ${day === 1 ? "día" : "días"}`)).join(", "));

export function PlatformSettingsSections({ data }: { data: PlatformSettingsOverview }) {
  const { issuer, taxes, notices, jobs, mfa_policy: mfa } = data.sections;
  const version = data.lock_version;

  return (
    <div className="grid gap-5 lg:grid-cols-2">
      <div className="lg:row-span-3">
        <SectionCard
          index={0}
          icon={Building2}
          title="Emisor de las facturas"
          updated={data.updated_at}
          action={
            <EditSection section="issuer" version={version} action={savePlatformSettings} title="Emisor de las facturas" description="Son los datos que aparecen como emisor en las facturas FQ01 y notas de crédito NQ01 que la plataforma emite a las agencias.">
              <TextField label="Razón social" name="name" required defaultValue={issuer.name} />
              <TextField label="RUC" name="ruc" required inputMode="numeric" maxLength={11} defaultValue={issuer.ruc} hint="11 dígitos, empieza con 20" />
              <TextField label="Domicilio fiscal" name="address" required defaultValue={issuer.address} icon={<MapPin size={17} />} />
              <div className="grid gap-3 sm:grid-cols-2">
                <TextField label="Correo de facturación" name="email" type="email" required defaultValue={issuer.email} icon={<Mail size={17} />} />
                <TextField label="Sitio web" name="web" defaultValue={issuer.web} />
              </div>
            </EditSection>
          }
        >
          <FieldList
            fields={[
              { label: "Razón social", value: issuer.name || "—" },
              { label: "RUC", value: issuer.ruc ? <span className="font-mono">{issuer.ruc}</span> : "—" },
              { label: "Domicilio fiscal", value: issuer.address || "—" },
              { label: "Correo", value: issuer.email || "—" },
              { label: "Sitio web", value: issuer.web || "—" },
            ]}
          />
        </SectionCard>
      </div>

      <SectionCard
        index={1}
        icon={Percent}
        title="Impuestos y moneda"
        action={
          <EditSection section="taxes" version={version} action={savePlatformSettings} title="Impuestos" description="El IGV se aplica a las facturas nuevas de suscripción. Las ya emitidas conservan el suyo.">
            <TextField label="IGV" name="igv_pct" type="number" inputMode="decimal" min={0} max={30} step="0.01" required defaultValue={taxes.igv_pct} hint="Porcentaje, de 0 a 30" />
          </EditSection>
        }
      >
        <FieldList
          fields={[
            { label: "IGV", value: `${taxes.igv_pct} %` },
            { label: "Moneda de cobro", value: taxes.currency === "PEN" ? "Soles (PEN)" : taxes.currency },
          ]}
        />
      </SectionCard>

      <SectionCard
        index={2}
        icon={BellRing}
        title="Avisos a las agencias"
        action={
          <EditSection section="notices" version={version} action={savePlatformSettings} title="Avisos a las agencias" description="Los procesos automáticos de la plataforma envían estos correos a cada agencia.">
            <TextField label="Fin de la prueba" name="trial_days" required defaultValue={notices.trial_days.join(", ")} hint="Días antes del fin, separados por coma. Por ejemplo: 7, 3, 1" />
            <TextField label="Aviso de uso del plan" name="usage_warn_pct" type="number" inputMode="numeric" min={50} max={99} required defaultValue={notices.usage_warn_pct} hint="Porcentaje del límite, de 50 a 99. Al 100 % siempre se avisa." />
            <TextField label="Vencimiento de llaves de API" name="api_key_days" type="number" inputMode="numeric" min={1} max={30} required defaultValue={notices.api_key_days} hint="Días antes del vencimiento" />
          </EditSection>
        }
      >
        <FieldList
          fields={[
            { label: "Fin de la prueba", value: `A ${days(notices.trial_days)} del fin` },
            { label: "Uso del plan", value: `Al ${notices.usage_warn_pct} % y al 100 % del límite` },
            { label: "Llaves de API", value: `${notices.api_key_days} ${notices.api_key_days === 1 ? "día" : "días"} antes de vencer` },
          ]}
        />
      </SectionCard>

      <SectionCard
        index={3}
        icon={RotateCcw}
        title="Procesos programados"
        action={
          <EditSection section="jobs" version={version} action={savePlatformSettings} title="Procesos programados" description="Los procesos de cada agencia y de la plataforma corren a su hora. Si el servidor estuvo apagado a esa hora, este ajuste decide qué pasa al volver.">
            <CatchUpField initial={jobs.catch_up} />
          </EditSection>
        }
      >
        <FieldList fields={[{ label: "Proceso perdido", value: jobs.catch_up ? "Corre una vez al volver a encender" : "Espera a su próxima hora" }]} />
      </SectionCard>

      <div className="lg:col-span-2">
        <MfaRolesCard
          index={4}
          roles={mfa.roles}
          off={mfa.off}
          updated={mfa.updated_at}
          info={<p>Política de la plataforma para los usuarios de todas las agencias. El Super Admin siempre entra con código. Un usuario marcado «Exigir código» al invitarlo lo sigue usando aunque su rol no lo pida, y quien lo activó por su cuenta también, salvo con «No pedir código a nadie».</p>}
          notice={mfa.off ? undefined : mfa.mode === "agencia" ? "Cada agencia decide sus roles en Configuración. Esta lista es la que usan mientras no la cambien." : "Esta lista aplica a todas las agencias."}
          editor={{ action: saveMfaPolicy, version: 0, mode: mfa.mode, description: "Elige a qué roles de las agencias se les pide el código de su aplicación de autenticación al entrar." }}
        />
      </div>
    </div>
  );
}

function CatchUpField({ initial }: { initial: boolean }) {
  const [checked, setChecked] = useState(initial);
  return <SwitchField label="Recuperar procesos perdidos" name="catch_up" checked={checked} onCheckedChange={setChecked} hint="Un proceso que no corrió a su hora se ejecuta una sola vez al volver, aunque se haya perdido varios días. Útil en un equipo que se apaga de noche." />;
}
