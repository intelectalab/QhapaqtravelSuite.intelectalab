import { Building2, Coins, Hash, History, Images, Landmark, Layers, Radio, Repeat, ScrollText, ShieldCheck, Wrench } from "lucide-react";
import type { Metadata } from "next";
import { NoAccess } from "@/components/shell/NoAccess";
import { PageHeader } from "@/components/shell/PageHeader";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { SectionLayout, SectionNav } from "@/components/ui/SectionNav";
import { TintCardTitle, TintTile } from "@/components/ui/Tinted";
import { AuditTrail, KpiGrid } from "@/features/admin/AdminParts";
import { AgencyLockoutCard, type AgencyLockoutOverview } from "@/features/admin/AgencyLockout";
import { BusinessHoursCard } from "@/features/admin/BusinessHours";
import { MfaRolesCard } from "@/features/admin/MfaRoles";
import { QuoteFollowUpSettingsCard } from "@/features/admin/QuoteFollowUpSettings";
import { SequencesTable, SettingsSections, type SettingsView } from "@/features/admin/Settings";
import { TransferSettingsCard } from "@/features/admin/TransferSettings";
import type { MfaSecurityOverview, SettingsOverview, TransferValidationSettings } from "@/lib/admin";
import { formatDateTime } from "@/lib/format";
import { resolveSections } from "@/lib/sections";
import { getQuoteFollowUpSettings } from "@/lib/server/quote-follow-up";
import { getResource } from "@/lib/server/resource";
import { updateMfaRoles } from "./actions";

export const metadata: Metadata = { title: "Configuración" };

async function TransferPayments({ manage }: { manage: boolean }) {
  const settings = await getResource<TransferValidationSettings>("/settings/transfer-validation", "No pudimos cargar la configuración de pagos.");
  return settings ? <TransferSettingsCard settings={settings} manage={manage} index={0} /> : null;
}

async function QuoteFollowUpSection() {
  const settings = await getQuoteFollowUpSettings();
  return settings ? <QuoteFollowUpSettingsCard settings={settings} index={0} /> : null;
}

async function Security({ manage }: { manage: boolean }) {
  const [security, lockout] = await Promise.all([getResource<MfaSecurityOverview>("/settings/security", "No pudimos cargar la verificación en dos pasos."), getResource<AgencyLockoutOverview>("/settings/security/lockout", "No pudimos cargar el bloqueo por intentos fallidos.")]);
  if (!security) return null;
  const notice = security.platform.off
    ? "La plataforma no pide código de verificación a ninguna agencia por ahora."
    : !security.editable
      ? "Los roles que piden código los define la plataforma para todas las agencias."
      : security.configured
        ? undefined
        : "Usas la lista que propone la plataforma. Cámbiala si tu agencia necesita otra.";
  return (
    <div className="grid gap-5">
      <MfaRolesCard
        index={0}
        roles={security.roles}
        off={security.off}
        updated={security.updated_at}
        notice={notice}
        info={<p>Roles internos de la agencia con sus usuarios activos o pendientes. Los clientes, pasajeros, agencias aliadas y proveedores entran por su portal y no usan código. Un usuario marcado «Exigir código» al invitarlo lo sigue usando aunque su rol no lo pida, y quien lo activó en Mi cuenta también, salvo con «No pedir código a nadie». Cada cambio queda en el historial.</p>}
        editor={manage && security.editable ? { action: updateMfaRoles, version: security.lock_version, description: "Elige a qué roles se les pide el código de su aplicación de autenticación al entrar. Los cambios aplican desde el siguiente ingreso." } : undefined}
      />
      {lockout && <AgencyLockoutCard data={lockout} manage={manage} index={1} />}
    </div>
  );
}

export default async function ConfiguracionPage({ searchParams }: PageProps<"/admin/configuracion">) {
  const [data, { seccion }] = await Promise.all([getResource<SettingsOverview>("/settings", "No pudimos cargar la configuración."), searchParams]);
  if (!data) return <NoAccess home="/dashboard" />;

  const { active, groups } = resolveSections(
    "/admin/configuracion",
    [
      { group: "Agencia", id: "agencia", label: "Datos, contacto y horario", icon: <Building2 size={15} /> },
      { group: "Agencia", id: "moneda", label: "Moneda e impuestos", icon: <Coins size={15} /> },
      { group: "Cómo vende", id: "politicas", label: "Políticas comerciales", icon: <ScrollText size={15} /> },
      { group: "Cómo vende", id: "canales", label: "Canales", icon: <Radio size={15} /> },
      { group: "Cómo vende", id: "pagos", label: "Pagos y transferencias", icon: <Landmark size={15} /> },
      { group: "Cómo vende", id: "seguimiento", label: "Seguimiento de cotizaciones", icon: <Repeat size={15} /> },
      { group: "Cómo vende", id: "catalogo", label: "Catálogo", icon: <Images size={15} /> },
      { group: "Cómo opera", id: "operacion", label: "Parámetros operativos", icon: <Wrench size={15} /> },
      { group: "Cómo opera", id: "series", label: "Series y correlativos", icon: <Hash size={15} /> },
      { group: "Control", id: "seguridad", label: "Seguridad", icon: <ShieldCheck size={15} /> },
      { group: "Control", id: "historial", label: "Historial de cambios", icon: <History size={15} /> },
    ],
    seccion,
  );

  const body =
    active === "series" ? (
      <Card>
        <TintCardTitle icon={Hash} title="Series y correlativos" aside={`${data.sequences.length} series`} />
        <SequencesTable rows={data.sequences} manage={data.can_manage} types={data.sequence_types} />
      </Card>
    ) : active === "historial" ? (
      <AuditTrail entries={data.history} empty="Todavía no hay cambios de configuración." />
    ) : active === "seguridad" ? (
      <Security manage={data.can_manage} />
    ) : active === "pagos" ? (
      <TransferPayments manage={data.can_manage} />
    ) : active === "seguimiento" ? (
      <QuoteFollowUpSection />
    ) : active === "agencia" ? (
      <div className="grid gap-5">
        <SettingsSections data={data} show="agencia" />
        <BusinessHoursCard hours={data.business_hours} manage={data.can_manage} index={2} />
      </div>
    ) : (
      <SettingsSections data={data} show={active as SettingsView} />
    );

  return (
    <>
      <PageHeader
        title="Configuración"
        subtitle={`Cómo trabaja ${data.agency.commercial_name}: datos, moneda, políticas, operación y canales.`}
        info={<InfoTip>Solo se guardan los campos que cambias y cada uno queda en la auditoría. Los cambios aplican a documentos nuevos; las cotizaciones, reservas y pagos ya emitidos conservan sus valores.</InfoTip>}
      />
      <KpiGrid>
        <TintTile icon={Layers} label="Plan" value={data.agency.plan} note={`Subdominio ${data.agency.subdomain}`} info={<p>Plan contratado de la suscripción de la agencia y subdominio de su sitio público. Se cambia en Suscripción y uso.</p>} />
        <TintTile icon={Radio} label="Canales activos" value={`${data.kpis.channels_on} de ${data.kpis.channels_allowed}`} note="Incluidos en tu plan" info={<p>Canales de venta encendidos en la sección Canales, frente a los que permite el plan contratado.</p>} />
        <TintTile icon={Hash} label="Series de documentos" value={data.kpis.sequences} note="Correlativos que solo avanzan" info={<p>Series de cotizaciones, reservas, comprobantes y demás documentos configuradas por sede. El número nunca retrocede ni se reutiliza.</p>} />
        <TintTile icon={History} label="Cambios en 30 días" value={data.kpis.changes_30d} note={data.kpis.updated_at ? `Último: ${formatDateTime(data.kpis.updated_at, false)}` : undefined} info={<p>Cambios de configuración guardados en los últimos 30 días, tomados del historial de cambios auditado.</p>} />
      </KpiGrid>
      <SectionLayout nav={<SectionNav label="Secciones de configuración" groups={groups} active={active} testId="settings-sections" />}>{body}</SectionLayout>
    </>
  );
}
