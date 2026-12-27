"use client";

import { Ban, Building2, CalendarClock, Calculator, Coins, Hash, Images, Mail, MapPin, Pencil, Phone, Plus, Radio, ScrollText, Settings2, ShieldCheck, Timer, TrendingUp, Wrench } from "lucide-react";
import Link from "next/link";
import { useState, type ReactNode } from "react";
import { createSequence, updateSequence, updateSettings } from "@/app/(backoffice)/admin/configuracion/actions";
import { DataTable } from "@/components/table/DataTable";
import { RowActions, RowIcon } from "@/components/table/RowActions";
import type { Column } from "@/components/table/types";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { ChipToggleGroup } from "@/components/ui/ChipToggleGroup";
import { FieldList } from "@/components/ui/Details";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { ADMIN_INITIAL, restGapMode, type AdminActionState, type SettingsOverview, type SettingsSequence } from "@/lib/admin";
import { cn } from "@/lib/cn";
import { formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { RISE, ToggleField, Warnings } from "./AdminParts";

const OPERATIONS: { key: string; label: string; unit: string; hint: string }[] = [
  { key: "voucher_hours_before", label: "Envío de vouchers", unit: "h antes", hint: "Cuántas horas antes del servicio se envía el voucher." },
  { key: "assign_expiry_min", label: "Vence una asignación sin confirmar", unit: "min", hint: "Tiempo que tiene un guía o conductor para aceptar." },
  { key: "checkin_tolerance_min", label: "Tolerancia de check-in", unit: "min", hint: "Margen para considerar puntual un recojo." },
  { key: "modify_min_hours", label: "Cambios hasta", unit: "h antes", hint: "Plazo mínimo para modificar un servicio." },
  { key: "max_pax_per_guide", label: "Pasajeros por guía", unit: "pax", hint: "Entre 1 y 40." },
  { key: "offline_sync_min", label: "Sincronización sin conexión", unit: "min", hint: "Cada cuánto sincroniza la app de campo." },
  { key: "pay_reminder_days", label: "Recordatorio de pago", unit: "días antes", hint: "Aviso al cliente antes del vencimiento." },
  { key: "trip_notice_hours", label: "Aviso de viaje próximo", unit: "h antes", hint: "Correo al cliente antes del inicio." },
  { key: "incident_escalate_min", label: "Escalar incidencia", unit: "min", hint: "Sin respuesta, se avisa a gerencia." },
  { key: "supplier_response_hours", label: "Respuesta del proveedor", unit: "h", hint: "Plazo para confirmar una solicitud. Se usa si el proveedor no tiene uno propio en su ficha." },
];

const OPERATION_LIMITS: Record<string, { min: number; max?: number }> = { max_pax_per_guide: { min: 1, max: 40 }, supplier_response_hours: { min: 1, max: 240 } };

const REST_GAP_OPTIONS = [
  { value: "avisar", label: "Solo avisar" },
  { value: "bloquear", label: "Bloquear" },
];

const CONVERTED_OPTIONS = [
  { value: "confirmada", label: "Confirmada" },
  { value: "pendiente_proveedor", label: "Pendiente de proveedor si falta confirmar algún servicio" },
];

const NO_SHOW_RULES: { key: string; label: string; hint: string }[] = [
  { key: "noshow_notify_advisor", label: "Avisar al asesor de la reserva", hint: "Recibe una notificación con el pasajero y el servicio." },
  { key: "noshow_incident", label: "Abrir una incidencia", hint: "Queda en Operaciones › Incidencias, asignada al coordinador de la orden." },
];

const NOTICE_RULES: { key: string; label: string; hint: string }[] = [
  { key: "b2b_agreement_email", label: "Avisar por correo el vencimiento del convenio B2B", hint: "Además de la campana del portal B2B, los usuarios de la agencia aliada reciben un correo a los 30 y 7 días y cuando vence." },
  { key: "quote_offers_in_documents", label: "Mostrar aéreo y hotel en la propuesta", hint: "El PDF de la propuesta y el enlace del cliente muestran las ofertas vigentes o emitidas, aparte del total del viaje." },
  { key: "docs_client_locale", label: "Voucher e itinerario en el idioma del cliente", hint: "Salen en el idioma que el cliente eligió en su portal o en el del sitio donde compró; si no eligió, en el idioma con clientes de Configuración › General. Los nombres de hoteles, servicios y puntos de recojo no se traducen. Apagado, todos salen en español. La factura y la confirmación siguen en español." },
  { key: "portal_doc_replace", label: "Reemplazar un documento aprobado desde el portal", hint: "El cliente puede volver a subir un documento de viaje ya aprobado. El nuevo vuelve a revisión y, si es identidad o permiso de un menor, frena las entradas nominativas hasta que lo apruebes." },
];

const CHECKIN_RULES: { key: string; label: string; hint: string }[] = [
  { key: "qr_requires_in_progress", label: "Escáner QR solo con el servicio en curso", hint: "El guía o conductor escanea pases solo después de iniciar el servicio en su asignación, como el check-in manual de la app (OPS-BR-50). Apagado, basta con estar asignado y que el servicio sea hoy." },
  { key: "qr_offline", label: "Escáner QR sin conexión", hint: "La app guarda los pases de los servicios del día del guía o conductor y valida el QR aunque no haya señal. Los ingresos se envían al volver la conexión; si dos teléfonos registran el mismo pase, se conserva la hora más temprana. Apagado, sin señal se marca al pasajero en la lista del servicio." },
];

const SHARED_RULES: { key: string; label: string; hint: string }[] = [
  { key: "shared_auto_join", label: "Unir solas las reservas a su salida", hint: "Al crearse la orden operativa de una reserva con un producto de modalidad Compartido, su tour o traslado se une a la salida abierta del mismo producto, fecha y hora, o crea una nueva. Apagado, cada reserva se asigna por separado como un servicio privado." },
  { key: "shared_split_language", label: "Separar las salidas por idioma", hint: "Un grupo en inglés y otro en español del mismo tour salen en salidas distintas, cada una con su guía. Apagado, todas las reservas de esa hora van juntas." },
];

const FIELD_RULES: { key: string; label: string; hint: string }[] = [
  { key: "schedule_warnings", label: "Avisar cruces de horario del itinerario", hint: "Al cotizar y en la reserva se avisa si dos servicios del mismo día se pisan, si un tour empieza antes de que llegue el vuelo o termina después del vuelo de regreso. Es un aviso que se marca como revisado, nunca un bloqueo." },
  { key: "cash_advance_in_profit", label: "Viáticos rendidos en el costo de la reserva", hint: "Lo que el guía gastó de su viático (entradas, alimentación, movilidad) se suma al costo en Finanzas › Rentabilidad; en una salida compartida se reparte por pasajeros. Apágalo si esos pagos ya están en el costo de los servicios." },
  { key: "b2b_white_label", label: "Documentos con la marca de la agencia aliada", hint: "En el portal B2B, el mayorista descarga el itinerario y los vouchers de sus reservas con su nombre, logo y color, sin los datos de tu agencia. Apagado, solo descarga los documentos con tu marca." },
];

const CANCEL_TOTAL_REASONS = [
  { value: "01", label: "01 · Anulación de la operación" },
  { value: "06", label: "06 · Devolución total" },
];

const CANCEL_PARTIAL_REASONS = [
  { value: "09", label: "09 · Disminución en el valor" },
  { value: "07", label: "07 · Devolución por ítem" },
];

const CANCEL_UNACCEPTED_OPTIONS = [
  { value: "pendiente", label: "Cancelar y dejar la nota pendiente" },
  { value: "al_aceptar", label: "Cancelar y emitir la nota cuando el OSE acepte" },
  { value: "bloquear", label: "Esperar a que el OSE lo acepte" },
];

const CANCEL_UNACCEPTED_TEXT: Record<string, string> = {
  pendiente: "Si la factura o boleta aún no está aceptada por el OSE, la reserva se cancela y la nota queda anotada como pendiente en el historial de la reserva: la emites tú desde Facturación.",
  al_aceptar: "Si la factura o boleta aún no está aceptada por el OSE, la reserva se cancela y la nota de crédito sale sola cuando el OSE acepte el comprobante.",
  bloquear: "Si la factura o boleta aún no está aceptada por el OSE, la cancelación espera a que lo esté.",
};

const DEBIT_REASONS = [
  { value: "01", label: "01 · Intereses por mora" },
  { value: "02", label: "02 · Aumento en el valor" },
  { value: "03", label: "03 · Penalidades u otros conceptos" },
  { value: "10", label: "10 · Ajustes de exportación" },
  { value: "11", label: "11 · Ajustes afectos al IVAP" },
];

const PRICE_LIMIT_OPTIONS = [
  { value: "simulador", label: "Solo en el simulador de reglas" },
  { value: "aplicar", label: "Limitar también el precio de venta" },
];

const PRICING_RULES: { key: "b2b_net_follows_season" | "b2b_pvp_web_rules" | "quote_b2b_agency_rules"; label: string; hint: string; on: string; off: string }[] = [
  { key: "b2b_net_follows_season", label: "El neto de las agencias aliadas sigue la temporada", hint: "Encendido, el neto pactado se multiplica por el factor de la temporada de la fecha, como pide la especificación 16. Apagado, el neto queda fijo todo el año, como en el prototipo.", on: "Sigue la temporada", off: "Fijo todo el año" },
  { key: "b2b_pvp_web_rules", label: "El precio sugerido de venta lleva las reglas del sitio web", hint: "Encendido, el precio sugerido que ve la agencia aliada suma las reglas de precio dinámico del canal Sitio web. Apagado, es la tarifa pública con su temporada y el mismo recargo que suba el neto de la agencia.", on: "Con reglas del sitio", off: "Tarifa pública" },
  { key: "quote_b2b_agency_rules", label: "La cotización para una agencia aliada usa las reglas del canal agencias", hint: "Encendido, si el cliente de la cotización es una agencia aliada se aplican las reglas de precio dinámico del canal Agencias, como en la reserva directa. Apagado, usa las reglas internas como cualquier cotización.", on: "Reglas de agencias", off: "Reglas internas" },
];

const PORTAL_DOC_NOTIFY_OPTIONS = [
  { value: "nadie", label: "No avisar" },
  { value: "asesor", label: "Al asesor de la reserva" },
  { value: "asesor_operaciones", label: "Al asesor y a Operaciones" },
];

export function SectionCard({ icon, title, updated, children, action, index }: { icon: typeof Building2; title: string; updated?: string | null; children: ReactNode; action?: ReactNode; index: number }) {
  return (
    <div style={{ animationDelay: `${index * 60}ms` }} className={RISE}>
      <Card className="lift h-full">
        <TintCardTitle icon={icon} title={title} aside={action} />
        {children}
        {updated && <p className="mt-3 text-[11.5px] text-fg-3">Actualizado el {formatDateTime(updated)}</p>}
      </Card>
    </div>
  );
}

export function EditSection({ section, version, title, description, children, action = updateSettings }: { section: string; version: number; title: string; description: string; children: ReactNode; action?: (state: AdminActionState, form: FormData) => Promise<AdminActionState> }) {
  const [warnings, setWarnings] = useState<string[]>([]);
  return (
    <>
      <PanelAction<AdminActionState>
        label="Editar"
        variant="ghost"
        size="sm"
        formId={`settings-${section}`}
        trigger={(open) => <RowIcon tone="edit" label={`Editar ${title.toLowerCase()}`} onClick={open} />}
        title={title}
        description={description}
        submitLabel="Guardar cambios"
        action={action}
        initial={ADMIN_INITIAL}
        onDone={(state) => setWarnings(state.warnings ?? [])}
      >
        {() => (
          <>
            <input type="hidden" name="section" value={section} />
            <input type="hidden" name="lock_version" value={version} />
            {children}
          </>
        )}
      </PanelAction>
      {warnings.length > 0 && (
        <div className="fixed bottom-5 right-5 z-40 max-w-sm" onClick={() => setWarnings([])}>
          <Warnings items={warnings} />
        </div>
      )}
    </>
  );
}

const ROUNDERS: Record<string, (value: number) => number> = { up: Math.ceil, down: Math.floor, nearest: Math.round };

function priceBreakdown(cost: number, markupPct: number, taxPct: number, rounding: string, mode: string, included: boolean) {
  const cents = (value: number) => Math.round(value * 100);
  const base = cents(cost);
  const markup = Math.round((base * markupPct) / 100);
  const step = Math.max(1, Math.round(Number(rounding || "0.01") * 100));
  const price = (ROUNDERS[mode] ?? Math.round)((base + markup) / step) * step;
  const net = included ? Math.round((price * 100) / (100 + taxPct)) : price;
  const tax = included ? price - net : Math.round((price * taxPct) / 100);
  return { cost: base / 100, markup: markup / 100, adjustment: (price - base - markup) / 100, price: price / 100, net: net / 100, tax: tax / 100, total: (net + tax) / 100 };
}

function PricePreview({ data }: { data: SettingsOverview }) {
  const currency = data.sections.currency.values;
  const policies = data.sections.policies.values;
  const [cost, setCost] = useState("1000");
  const markupPct = policies.markup_pct ?? 25;
  const taxPct = currency.tax_pct ?? 18;
  const base = currency.base_currency ?? "PEN";
  const alt = currency.alt_currency ?? "USD";
  const amount = Number(cost.replace(",", "."));
  const included = currency.price_with_tax ?? true;
  const result = priceBreakdown(Number.isFinite(amount) && amount > 0 ? amount : 0, markupPct, taxPct, currency.rounding ?? "0.01", currency.round_mode ?? "nearest", included);
  const rounding = data.options.rounding.find((item) => item.value === currency.rounding)?.label ?? currency.rounding;
  const mode = data.options.round_modes.find((item) => item.value === currency.round_mode)?.label.toLowerCase() ?? "";
  const lines = [
    { label: "Costo de proveedores", value: result.cost },
    { label: `Margen sugerido ${markupPct} %`, value: result.markup },
    ...(result.adjustment !== 0 ? [{ label: `Redondeo ${rounding?.toLowerCase()} ${mode}`.trim(), value: result.adjustment }] : []),
    { label: included ? "Precio por persona de la tarifa (con IGV)" : "Precio por persona de la tarifa (sin IGV)", value: result.price, strong: true },
    { label: "Valor de venta", value: result.net },
    { label: included ? `IGV incluido ${taxPct} %` : `IGV ${taxPct} %`, value: result.tax },
  ];
  return (
    <SectionCard index={6} icon={Calculator} title="Vista previa del cálculo" action={<InfoTip label="Cómo se calcula">Usa el margen sugerido de Políticas comerciales y el IGV, el redondeo y el tipo de cambio guardados aquí. Es un ejemplo: cada cotización aplica las reglas y tarifas de sus productos.</InfoTip>}>
      <div className="mb-3 max-w-[220px]">
        <TextField label={`Costo de ejemplo (${base})`} name="preview_cost" type="number" inputMode="decimal" min={0} value={cost} onChange={(event) => setCost(event.target.value)} />
      </div>
      <ul className="flex flex-col">
        {lines.map((line) => (
          <li key={line.label} className={cn("flex items-center justify-between gap-3 border-t border-line-2 py-2 text-[13.5px] first:border-t-0", line.strong && "font-semibold")}>
            <span className="text-fg-2">{line.label}</span>
            <span className="font-mono">{formatMoney(line.value, base)}</span>
          </li>
        ))}
        <li className="mt-1 flex items-center justify-between gap-3 rounded-[12px] bg-[color-mix(in_srgb,var(--t4)_10%,var(--surface))] px-3 py-2.5 text-[15px] font-bold">
          <span>Precio final</span>
          <span className="font-mono">{formatMoney(result.total, base)}</span>
        </li>
        {base === "PEN" && data.fx && data.fx.rate > 0 && (
          <li className="flex items-center justify-between gap-3 px-3 py-2 text-[13px] text-fg-2">
            <span>Equivale a</span>
            <span className="font-mono" title={`Tipo de cambio S/ ${data.fx.rate.toFixed(3)} del ${formatDate(data.fx.date)}`}>{formatMoney(result.total / data.fx.rate, alt)}</span>
          </li>
        )}
      </ul>
      <p className="mt-2 text-[12px] text-fg-3">{included ? "La tarifa es el precio final: el IGV se desglosa desde adentro en el sitio, las cotizaciones y las reservas directas. El margen se mide sobre el valor de venta." : "La tarifa no incluye IGV: el impuesto se suma encima en el sitio, las cotizaciones y las reservas directas."} El redondeo solo se aplica al precio por persona que sale de la tarifa.</p>
    </SectionCard>
  );
}

function ChannelDependency({ channel }: { channel: SettingsOverview["channels"][number] }) {
  const integration = channel.integration;
  if (!integration) return null;
  return (
    <span className="mt-1 flex flex-wrap items-center gap-1.5 text-[11.5px] text-fg-3" title={integration.warning ?? undefined}>
      Depende de
      <Link href="/admin/integraciones" className="font-semibold text-fg-2 hover:text-accent hover:underline">
        {integration.name}
      </Link>
      <Badge tone={integration.ready ? "ok" : "warn"}>{integration.status_label}</Badge>
    </span>
  );
}

const numberField = (name: string, label: string, value: number | undefined, min: number, max: number, hint?: string) => <TextField label={label} name={name} type="number" inputMode="numeric" min={min} max={max} required defaultValue={value} hint={hint} />;

export type SettingsView = "agencia" | "moneda" | "politicas" | "operacion" | "canales" | "catalogo";

export function SettingsSections({ data, show }: { data: SettingsOverview; show: SettingsView }) {
  const { agency, sections, options, can_manage: manage } = data;
  const general = sections.general.values;
  const currency = sections.currency.values;
  const policies = sections.policies.values;
  const ops = sections.operations.values;
  const label = (list: { value: string; label: string }[], value?: string) => list.find((item) => item.value === value)?.label ?? value ?? "—";

  return (
    <div className={cn("grid items-start gap-5", (show === "agencia" || show === "moneda") && "xl:grid-cols-2")}>
      {show === "agencia" && (
      <SectionCard
        index={0}
        icon={Building2}
        title="Datos de la agencia"
        action={
          manage && (
            <EditSection section="agency" version={agency.lock_version} title="Datos de la agencia" description="La razón social, el RUC y el país solo los cambia la plataforma, porque requieren validación.">
              <div className="grid grid-cols-[minmax(0,1fr)_110px] gap-3">
                <TextField label="Nombre comercial" name="commercial_name" required defaultValue={agency.commercial_name} />
                <TextField label="Iniciales" name="logo_initials" required maxLength={3} defaultValue={agency.logo_initials} hint="Hasta 3 letras" />
              </div>
              <TextField label="Domicilio fiscal" name="fiscal_address" required defaultValue={agency.fiscal_address} icon={<MapPin size={17} />} />
              <TextField label="Representante legal" name="legal_rep" defaultValue={agency.legal_rep ?? undefined} />
              <SelectField label="Zona horaria" name="timezone" options={options.timezones.map((value) => ({ value, label: value.replace("America/", "").replace("_", " ") }))} defaultValue={agency.timezone} />
            </EditSection>
          )
        }
      >
        <div className="mb-3 flex items-center gap-3">
          <span className="grid h-12 w-12 place-items-center rounded-[14px] bg-brand text-[16px] font-bold text-brand-fg shadow-[0_10px_20px_-12px_var(--brand)]">{agency.logo_initials}</span>
          <div className="min-w-0">
            <p className="truncate text-[15px] font-semibold">{agency.commercial_name}</p>
            <p className="truncate text-[12.5px] text-fg-3">{agency.legal_name}</p>
          </div>
        </div>
        <FieldList
          fields={[
            { label: "RUC", value: <span className="font-mono">{agency.ruc}</span> },
            { label: "Domicilio fiscal", value: agency.fiscal_address },
            { label: "Representante", value: agency.legal_rep ?? "—" },
            { label: "Zona horaria", value: `${agency.timezone} · ${agency.country}` },
          ]}
        />
      </SectionCard>
      )}

      {show === "agencia" && (
      <SectionCard
        index={1}
        icon={Mail}
        title="Contacto y preferencias"
        updated={sections.general.updated_at}
        action={
          manage && (
            <EditSection section="general" version={sections.general.lock_version} title="Contacto y preferencias" description="Aparecen en cotizaciones, vouchers y correos a clientes.">
              <TextField label="Correo de la agencia" name="email" type="email" required defaultValue={general.email} icon={<Mail size={17} />} />
              <div className="grid grid-cols-2 gap-3">
                <TextField label="Teléfono" name="phone" defaultValue={general.phone} icon={<Phone size={17} />} />
                <TextField label="Sitio web" name="web" defaultValue={general.web} />
              </div>
              <TextField
                label="Teléfono de emergencias 24/7"
                name="emergency_phone"
                type="tel"
                inputMode="tel"
                defaultValue={general.emergency_phone ?? ""}
                placeholder={general.phone ? `Si lo dejas vacío se usa ${general.phone}` : "Si lo dejas vacío se usa el teléfono de la agencia"}
                icon={<Phone size={17} />}
                wrapperTestId="settings-emergency-phone"
                tip="El número que tus pasajeros llaman cuando algo sale mal fuera de horario, por ejemplo el celular del coordinador de turno. Sale en el voucher, el portal y la app del pasajero, el portal del proveedor, el pie de tu sitio web y la variable {{telefono_emergencia}} de las plantillas. El teléfono de arriba es el de la oficina."
              />
              <TextField label="Dirección de atención" name="address" required defaultValue={general.address} icon={<MapPin size={17} />} />
              <TextField label="Registro MINCETUR" name="mincetur_registry" defaultValue={general.mincetur_registry} />
              <div className="grid grid-cols-2 gap-3">
                <SelectField label="Idioma" name="lang" options={options.langs} defaultValue={general.lang} />
                <SelectField label="Formato de fecha" name="date_format" options={options.date_formats.map((item) => ({ value: item.value, label: `${item.value} · ${item.label}` }))} defaultValue={general.date_format} />
              </div>
              <SelectField label="Sede principal" name="main_sede_id" options={options.sedes} defaultValue={general.main_sede_id} />
              {options.client_locales && (
                <SelectField
                  label="Idioma del portal del pasajero y de los correos al cliente"
                  name="client_locale"
                  options={options.client_locales}
                  defaultValue={general.client_locale ?? "es"}
                  testId="settings-client-locale"
                  hint="Se usa cuando el cliente no eligió idioma. Si compró en el sitio en inglés o lo cambió en su portal, se respeta su elección."
                />
              )}
            </EditSection>
          )
        }
      >
        <FieldList
          fields={[
            { label: "Correo", value: general.email ?? "—" },
            { label: "Teléfono", value: general.phone ?? "—" },
            {
              label: "Emergencias 24/7",
              value: general.emergency_phone ? (
                general.emergency_phone
              ) : (
                <span className="inline-flex items-center gap-1.5 text-fg-3">
                  Usa el teléfono de la agencia
                  <InfoTip>Mientras no definas un teléfono de emergencias, el voucher, el portal y la app del pasajero, el portal del proveedor y el pie del sitio muestran el teléfono de la agencia o, si no hay, el de la sede principal.</InfoTip>
                </span>
              ),
            },
            { label: "Web", value: general.web ?? "—" },
            { label: "Sede principal", value: data.main_sede ?? "Sin definir" },
            { label: "Idioma y fecha", value: `${label(options.langs, general.lang)} · ${general.date_format ?? "—"}` },
            ...(options.client_locales
              ? [
                  {
                    label: "Idioma con clientes",
                    value: (
                      <span className="inline-flex items-center gap-1.5">
                        {label(options.client_locales, general.client_locale ?? "es")}
                        <InfoTip>Idioma del portal del pasajero y de los correos al cliente (reservas, cotizaciones, comprobantes y enlaces de pago) cuando el cliente no eligió uno. Por defecto, español. Según el país usa inglés para clientes de países no hispanohablantes. Los correos internos del equipo siguen en español.</InfoTip>
                      </span>
                    ),
                  },
                ]
              : []),
            { label: "MINCETUR", value: general.mincetur_registry ?? "—" },
          ]}
        />
      </SectionCard>
      )}

      {show === "moneda" && (
      <SectionCard
        index={2}
        icon={Coins}
        title="Moneda e impuestos"
        updated={sections.currency.updated_at}
        action={
          manage && (
            <EditSection section="currency" version={sections.currency.lock_version} title="Moneda e impuestos" description="Los cambios aplican a documentos nuevos. Los ya emitidos conservan sus valores.">
              <div className="grid grid-cols-2 gap-3">
                <SelectField label="Moneda base" name="base_currency" options={[{ value: "PEN", label: "Soles (PEN)" }, { value: "USD", label: "Dólares (USD)" }]} defaultValue={currency.base_currency} hint={data.base_locked ? "Bloqueada: ya hay reservas o pagos." : undefined} />
                <SelectField label="Moneda alterna" name="alt_currency" options={options.alt_currencies} defaultValue={currency.alt_currency} />
              </div>
              {numberField("tax_pct", "IGV (%)", currency.tax_pct, 0, 30)}
              <ToggleField label="Precios con IGV incluido" name="price_with_tax" defaultChecked={Boolean(currency.price_with_tax)} hint="Si está apagado, el IGV se suma al final." />
              <div className="grid grid-cols-2 gap-3">
                <SelectField label="Redondeo" name="rounding" options={options.rounding} defaultValue={currency.rounding} />
                <SelectField label="Cómo redondear" name="round_mode" options={options.round_modes} defaultValue={currency.round_mode} />
              </div>
              <SelectField label="Fuente del tipo de cambio" name="fx_source" options={options.fx_sources.map((value) => ({ value, label: value }))} defaultValue={currency.fx_source} />
              {numberField("invoice_void_days", "Plazo para dar de baja un comprobante (días)", currency.invoice_void_days ?? 7, 1, 30, "Días desde la emisión en que una factura o boleta se puede dar de baja ante el OSE. Pasado el plazo, se anula con nota de crédito. Confírmalo con tu contador.")}
              <ToggleField label="Cobrar en varias monedas" name="charge_multi_currency" defaultChecked={Boolean(currency.charge_multi_currency)} hint="Encendido, cada tarifa puede tener su precio en otra moneda de cobro y la tienda en línea cobra ese precio si el cliente elige esa moneda. Apagado, la moneda que elige el cliente solo cambia lo que ve: se cobra en la moneda de la tarifa." />
              <ToggleField label="IGV 0 % al cliente no domiciliado" name="foreign_zero_tax" defaultChecked={currency.foreign_zero_tax ?? true} hint="Encendido, las cotizaciones y las reservas directas de un cliente con país distinto de Perú salen sin IGV (exportación de servicios). Apagado, se aplica la tasa de la agencia a todos. Confírmalo con tu contador." />
              <div className="flex flex-col gap-3 border-t border-line-2 pt-4">
                <p className="text-[13px] font-semibold text-fg">Nota de crédito al cancelar una reserva</p>
                <div className="grid grid-cols-2 gap-3">
                  <SelectField label="Motivo si anula todo el comprobante" name="cancel_note_total_reason" options={CANCEL_TOTAL_REASONS} defaultValue={currency.cancel_note_total_reason ?? "01"} />
                  <SelectField label="Motivo si anula una parte" name="cancel_note_partial_reason" options={CANCEL_PARTIAL_REASONS} defaultValue={currency.cancel_note_partial_reason ?? "09"} />
                </div>
                <SelectField label="Si el comprobante aún no está aceptado" name="cancel_note_unaccepted" options={CANCEL_UNACCEPTED_OPTIONS} defaultValue={currency.cancel_note_unaccepted ?? "pendiente"} hint="«Emitir cuando el OSE acepte» la saca sola al llegar la respuesta. Con «Esperar», no se puede cancelar la reserva hasta entonces. Confirma los motivos con tu contador." />
              </div>
              <div className="flex flex-col gap-3 border-t border-line-2 pt-4">
                <p className="text-[13px] font-semibold text-fg">Nota de débito</p>
                <div className="grid grid-cols-2 gap-3">
                  <TextField label="Serie para facturas" name="debit_note_series_invoice" maxLength={4} defaultValue={currency.debit_note_series_invoice ?? ""} placeholder={currency.debit_note_series_automatic?.F ?? "FD01"} hint="Empieza con F. Vacía, usa la serie automática." />
                  <TextField label="Serie para boletas" name="debit_note_series_receipt" maxLength={4} defaultValue={currency.debit_note_series_receipt ?? ""} placeholder={currency.debit_note_series_automatic?.B ?? "BD01"} hint="Empieza con B. Vacía, usa la serie automática." />
                </div>
                <ChipToggleGroup label="Motivos que se pueden elegir" name="debit_note_reasons" options={DEBIT_REASONS} defaultValue={currency.debit_note_reasons ?? ["01", "02", "03"]} hint="Catálogo 10 de SUNAT. Deja al menos uno." />
                <ToggleField label="Crear una cuenta por cobrar" name="debit_note_receivable" defaultChecked={Boolean(currency.debit_note_receivable)} hint="Encendido, cada nota de débito abre un cargo por su total en la reserva y aparece en Cobranza. Apagado, solo se emite el comprobante." />
              </div>
            </EditSection>
          )
        }
      >
        <FieldList
          fields={[
            { label: "Monedas", value: `${currency.base_currency ?? "PEN"} base · ${currency.alt_currency ?? "USD"} alterna` },
            { label: "IGV", value: `${currency.tax_pct ?? 18} % · ${currency.price_with_tax ? "incluido en precios" : "se suma al final"}` },
            { label: "Redondeo", value: `${label(options.rounding, currency.rounding)} · ${label(options.round_modes, currency.round_mode).toLowerCase()}` },
            { label: "Baja de comprobantes", value: `Hasta ${currency.invoice_void_days ?? 7} días desde la emisión` },
            { label: "Cobro en la tienda", value: currency.charge_multi_currency ? "En varias monedas: precio propio por moneda de cobro" : "Solo en la moneda de la tarifa" },
            {
              label: "Cliente no domiciliado",
              value: (
                <span className="flex items-center gap-1.5">
                  <span className="truncate">{(currency.foreign_zero_tax ?? true) ? "IGV 0 %" : "Tasa de la agencia"}</span>
                  <InfoTip label="IGV del cliente no domiciliado">Se aplica igual en la cotización y en la reserva directa, según el país del cliente. Encendido, un cliente de fuera de Perú no paga IGV (exportación de servicios); apagado, paga la tasa de la agencia. Confírmalo con tu contador.</InfoTip>
                </span>
              ),
            },
            {
              label: "Nota de crédito al cancelar",
              value: (
                <span className="flex items-center gap-1.5">
                  <span className="truncate">{`Motivo ${currency.cancel_note_total_reason ?? "01"} total · ${currency.cancel_note_partial_reason ?? "09"} parcial`}</span>
                  <InfoTip label="Nota de crédito al cancelar">
                    Al cancelar una reserva con devolución, la nota de crédito sale con el motivo del catálogo 09 de SUNAT que elijas: uno si anula todo el comprobante y otro si anula una parte. {CANCEL_UNACCEPTED_TEXT[currency.cancel_note_unaccepted ?? "pendiente"] ?? CANCEL_UNACCEPTED_TEXT.pendiente} Confírmalo con tu contador.
                  </InfoTip>
                </span>
              ),
            },
            {
              label: "Nota de débito",
              value: (
                <span className="flex items-center gap-1.5">
                  <span className="truncate">{`${currency.debit_note_series_invoice ?? currency.debit_note_series_automatic?.F ?? "FD01"} y ${currency.debit_note_series_receipt ?? currency.debit_note_series_automatic?.B ?? "BD01"} · motivos ${(currency.debit_note_reasons ?? ["01", "02", "03"]).join(", ")}`}</span>
                  <InfoTip label="Nota de débito">
                    Sale con la serie que empieza como el comprobante que modifica: F para facturas y B para boletas. Si no eliges una, se usa la primera serie de notas de débito activa (FD01 y BD01 de fábrica). Al emitirla, Facturación solo ofrece los motivos del catálogo 10 de SUNAT que habilites aquí. {currency.debit_note_receivable ? "Cada nota abre una cuenta por cobrar por su total en la reserva." : "No crea una cuenta por cobrar: el cobro se registra aparte."} Confírmalo con tu contador.
                  </InfoTip>
                </span>
              ),
            },
            {
              label: "Tipo de cambio",
              value: data.fx ? (
                <Link href="/admin/monedas" className="hover:text-accent hover:underline">
                  S/ {data.fx.rate.toFixed(3)} al {formatDate(data.fx.date)}
                </Link>
              ) : (
                "Sin registrar"
              ),
            },
          ]}
        />
      </SectionCard>
      )}

      {show === "moneda" && <PricePreview data={data} />}

      {show === "politicas" && (
      <SectionCard
        index={3}
        icon={ScrollText}
        title="Políticas comerciales"
        updated={sections.policies.updated_at}
        action={
          manage && (
            <EditSection section="policies" version={sections.policies.lock_version} title="Políticas comerciales" description="Se copian a cada cotización nueva; las ya enviadas conservan las suyas.">
              <div className="grid grid-cols-2 gap-3">
                {numberField("quote_validity_days", "Validez de cotización (días)", policies.quote_validity_days, 1, 60, "De 1 a 60 días")}
                {numberField("hold_minutes", "Retención de cupos (min)", policies.hold_minutes, 5, 1440, "De 5 a 1 440 min")}
                {numberField("markup_pct", "Margen sugerido (%)", policies.markup_pct, 0, 300)}
                {numberField("max_discount_pct", "Descuento sin aprobación (%)", policies.max_discount_pct, 0, 30, "Más que esto pide aprobación de Gerencia")}
                {numberField("approval_margin_pct", "Margen mínimo sin aprobación (%)", policies.approval_margin_pct, 0, 80, "Menos que esto pide aprobación de Gerencia")}
                {numberField("discount_cap_pct", "Tope de descuento (%)", policies.discount_cap_pct, 0, 50, "Ni con aprobación se supera")}
                {numberField("advance_pct", "Anticipo (%)", policies.advance_pct, 0, 100, "Se cobra al convertir una cotización o confirmar una reserva. La web usa la regla de adelanto de cada producto")}
                {numberField("balance_days_before", "Saldo vence (días antes)", policies.balance_days_before, 0, 365, "Días antes del inicio del viaje")}
              </div>
              <TextArea label="Política de cancelación" name="cancel_text" rows={3} required defaultValue={policies.cancel_text} />
              <TextArea label="Cambios" name="modify_text" rows={2} defaultValue={policies.modify_text} />
              <TextArea label="No presentarse" name="noshow_text" rows={2} defaultValue={policies.noshow_text} />
              <TextArea label="Reembolsos" name="refund_text" rows={2} defaultValue={policies.refund_text} />
              <SelectField label="Estado inicial de la reserva convertida" name="converted_status" options={CONVERTED_OPTIONS} defaultValue={policies.converted_status ?? "confirmada"} hint="Con «Pendiente de proveedor», la reserva pasa sola a confirmada cuando el último proveedor confirma su servicio." />
              <div className="grid grid-cols-2 gap-3">
                {numberField("third_party_markup_pct", "Margen sobre tarifa neta de terceros (%)", policies.third_party_markup_pct ?? 15, 0, 100, "Se suma a la tarifa neta de hoteles buscados en un proveedor externo. Se puede cambiar en cada oferta")}
                <SelectField label="Proveedor externo en el catálogo" name="third_party_provider_id" options={[{ value: "", label: "Sin vincular" }, ...(data.options.third_party_providers ?? [])]} defaultValue={policies.third_party_provider_id ?? ""} hint="Proveedor del catálogo al que se cargan el costo y las penalidades de las reservas con el proveedor externo." />
              </div>
            </EditSection>
          )
        }
      >
        <div className="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
          {[
            { label: "Validez", value: `${policies.quote_validity_days ?? "—"} días`, icon: CalendarClock },
            { label: "Retención", value: `${policies.hold_minutes ?? "—"} min`, icon: Timer },
            { label: "Margen sugerido", value: `${policies.markup_pct ?? "—"} %`, icon: TrendingUp },
            { label: "Margen mínimo", value: `${policies.approval_margin_pct ?? 15} %`, icon: ShieldCheck },
            { label: "Descuento libre", value: `${policies.max_discount_pct ?? "—"} %`, icon: Hash },
            { label: "Tope de descuento", value: `${policies.discount_cap_pct ?? 10} %`, icon: Ban },
            { label: "Anticipo", value: `${policies.advance_pct ?? "—"} %`, icon: Coins },
            { label: "Saldo", value: `${policies.balance_days_before ?? "—"} días antes`, icon: CalendarClock },
          ].map((item) => (
            <span key={item.label} className="group rounded-[12px] bg-[color-mix(in_srgb,var(--t3)_8%,var(--surface))] px-3 py-2 transition-transform duration-300 hover:-translate-y-0.5">
              <span className="flex items-center gap-1.5 text-[11.5px] font-semibold text-t3">
                <item.icon size={13} className="transition-transform duration-300 group-hover:-rotate-12" />
                {item.label}
              </span>
              <b className="text-[16px]">{item.value}</b>
            </span>
          ))}
        </div>
        <FieldList
          fields={[
            {
              label: "Cancelación",
              value: (
                <span className="flex items-center gap-1.5">
                  <span className="truncate">{policies.cancel_text}</span>
                  <InfoTip label="Políticas completas">
                    <span className="flex flex-col gap-2 text-left">
                      {[policies.cancel_text, policies.modify_text, policies.noshow_text, policies.refund_text].filter(Boolean).map((item) => (
                        <span key={item}>{item}</span>
                      ))}
                    </span>
                  </InfoTip>
                </span>
              ),
            },
            {
              label: "Proveedores externos",
              value: (
                <span className="flex items-center gap-1.5">
                  <span className="truncate">
                    Margen {policies.third_party_markup_pct ?? 15} % · {(data.options.third_party_providers ?? []).find((option) => option.value === policies.third_party_provider_id)?.label ?? "sin proveedor vinculado"}
                  </span>
                  <InfoTip label="Inventario de terceros">El margen se suma a la tarifa neta de los hoteles que buscas en un proveedor externo desde la cotización; el tipo de cambio queda guardado en cada oferta. El proveedor vinculado recibe el costo y las penalidades como cuentas por pagar. Sin vincularlo, la reserva se emite pero su costo no genera cuenta por pagar.</InfoTip>
                </span>
              ),
            },
            {
              label: "Reserva convertida",
              value: (
                <span className="flex items-center gap-1.5">
                  <span className="truncate">{policies.converted_status === "pendiente_proveedor" ? "Pendiente de proveedor si falta confirmar algún servicio" : "Confirmada"}</span>
                  <InfoTip label="Estado inicial de la reserva convertida">Estado con el que nace la reserva al convertir una cotización aprobada. «Confirmada» es el comportamiento de siempre. «Pendiente de proveedor» se usa solo si algún servicio obligatorio con proveedor sigue sin confirmar, y la reserva pasa a confirmada cuando el último proveedor responde.</InfoTip>
                </span>
              ),
            },
          ]}
        />
      </SectionCard>
      )}

      {show === "operacion" && (
      <SectionCard
        index={4}
        icon={Wrench}
        title="Parámetros operativos"
        updated={sections.operations.updated_at}
        action={
          manage && (
            <EditSection section="operations" version={sections.operations.lock_version} title="Parámetros operativos" description="Todos son números enteros desde 0.">
              <div className="grid grid-cols-2 gap-3">
                {OPERATIONS.map((item) => (
                  <TextField key={item.key} label={`${item.label} (${item.unit})`} name={item.key} type="number" inputMode="numeric" min={OPERATION_LIMITS[item.key]?.min ?? 0} max={OPERATION_LIMITS[item.key]?.max} required defaultValue={ops[item.key]} />
                ))}
              </div>
              <div className="mt-2 flex flex-col gap-3 border-t border-line-2 pt-4">
                <p className="text-[13px] font-semibold text-fg">Si un pasajero no se presenta</p>
                {NO_SHOW_RULES.map((rule) => (
                  <ToggleField key={rule.key} label={rule.label} name={rule.key} defaultChecked={Boolean(ops[rule.key])} hint={rule.hint} />
                ))}
                <p className="text-[12.5px] text-fg-3">No se genera un cargo: la política de no-show del producto solo impide devolver lo pagado.</p>
              </div>
              <div className="mt-2 border-t border-line-2 pt-4">
                <SelectField label="Descanso de 6 horas" name="rest_gap_mode" options={REST_GAP_OPTIONS} defaultValue={restGapMode(ops)} hint="Qué pasa si un guía, conductor o vehículo tiene otro servicio de otra orden o una salida programada a menos de 6 horas." />
              </div>
              <div className="mt-2 border-t border-line-2 pt-4">
                <SelectField label="Documento subido desde el portal" name="portal_doc_notify" options={PORTAL_DOC_NOTIFY_OPTIONS} defaultValue={String(ops.portal_doc_notify ?? "nadie")} hint="A quién le llega un aviso en la campana cuando un cliente o pasajero sube un documento de viaje." />
              </div>
              <div className="mt-2 flex flex-col gap-3 border-t border-line-2 pt-4">
                <p className="text-[13px] font-semibold text-fg">Avisos y documentos</p>
                {NOTICE_RULES.map((rule) => (
                  <ToggleField key={rule.key} label={rule.label} name={rule.key} defaultChecked={Boolean(ops[rule.key])} hint={rule.hint} />
                ))}
              </div>
              <div className="mt-2 flex flex-col gap-3 border-t border-line-2 pt-4">
                <p className="text-[13px] font-semibold text-fg">Salidas compartidas</p>
                {SHARED_RULES.map((rule) => (
                  <ToggleField key={rule.key} label={rule.label} name={rule.key} defaultChecked={Boolean(ops[rule.key])} hint={rule.hint} />
                ))}
                <TextField label="Hora de corte del mínimo (h antes)" name="shared_cutoff_hours" type="number" inputMode="numeric" min={0} max={240} required defaultValue={ops.shared_cutoff_hours ?? 48} hint="Cuántas horas antes de la salida se avisa a operaciones si todavía no llega al mínimo de pasajeros del producto." />
              </div>
              <div className="mt-2 flex flex-col gap-3 border-t border-line-2 pt-4">
                <p className="text-[13px] font-semibold text-fg">Itinerario, viáticos y marca blanca</p>
                {FIELD_RULES.map((rule) => (
                  <ToggleField key={rule.key} label={rule.label} name={rule.key} defaultChecked={Boolean(ops[rule.key] ?? true)} hint={rule.hint} />
                ))}
                <div className="grid gap-3 sm:grid-cols-2">
                  <TextField label="Duración supuesta de un servicio (min)" name="schedule_default_min" type="number" inputMode="numeric" min={5} max={720} required defaultValue={ops.schedule_default_min ?? 60} hint="Para revisar cruces cuando el servicio no tiene duración en el catálogo." />
                  <TextField label="Tope del viático (% del costo previsto)" name="cash_advance_cap_pct" type="number" inputMode="numeric" min={0} max={300} required defaultValue={ops.cash_advance_cap_pct ?? 100} hint="Si el efectivo entregado supera este porcentaje del costo previsto, se pide confirmar el aviso. 0 lo desactiva." />
                </div>
              </div>
              <div className="mt-2 flex flex-col gap-3 border-t border-line-2 pt-4">
                <p className="text-[13px] font-semibold text-fg">Check-in con QR</p>
                {CHECKIN_RULES.map((rule) => (
                  <ToggleField key={rule.key} label={rule.label} name={rule.key} defaultChecked={Boolean(ops[rule.key])} hint={rule.hint} />
                ))}
              </div>
            </EditSection>
          )
        }
      >
        <ul className="grid gap-1.5 sm:grid-cols-2">
          {OPERATIONS.map((item) => (
            <li key={item.key} title={item.hint} className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
              <span className="truncate text-fg-2">{item.label}</span>
              <b className="flex-none font-semibold">
                {ops[item.key] ?? "—"} <span className="text-[11.5px] font-medium text-fg-3">{item.unit}</span>
              </b>
            </li>
          ))}
          <li className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
            <span className="flex min-w-0 items-center gap-1 text-fg-2">
              <span className="truncate">Descanso de 6 horas</span>
              <InfoTip label="Descanso de 6 horas">Si un recurso tiene otro servicio de otra orden o una salida programada a menos de 6 horas: «Solo avisar» pide confirmar que asumes la advertencia; «Bloquear» impide la asignación, como la regla OPS-BR-21 de la especificación.</InfoTip>
            </span>
            <b className="flex-none font-semibold">{label(REST_GAP_OPTIONS, restGapMode(ops))}</b>
          </li>
          <li className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
            <span className="flex min-w-0 items-center gap-1 text-fg-2">
              <span className="truncate">Documento subido desde el portal</span>
              <InfoTip label="Documento subido desde el portal">Cuando un cliente o pasajero sube un documento de viaje, puede llegar un aviso a la campana del asesor de la reserva o también a Operaciones. La especificación no lo pide: por defecto no se avisa y el documento espera en Operaciones › Documentos de viaje.</InfoTip>
            </span>
            <b className="flex-none font-semibold">{label(PORTAL_DOC_NOTIFY_OPTIONS, String(ops.portal_doc_notify ?? "nadie"))}</b>
          </li>
        </ul>
        {[
          { title: "Si un pasajero no se presenta", rules: NO_SHOW_RULES, info: null },
          { title: "Avisos y documentos", rules: NOTICE_RULES, info: "El idioma del cliente viene encendido: un pasajero extranjero recibe su voucher y su itinerario en su idioma, y una agencia que no configuró idioma sigue en español. Los demás vienen apagados: el aviso del convenio sale solo por la campana del portal B2B, las ofertas de aéreo y hotel quedan solo en la cotización interna y un documento aprobado ya no se puede reemplazar desde el portal." },
          { title: "Salidas compartidas", rules: SHARED_RULES, info: `Encendidos por defecto: la propuesta de salidas compartidas pide unir solas las reservas y separar los grupos por idioma. El aviso de mínimo sale ${ops.shared_cutoff_hours ?? 48} horas antes de la salida.` },
          { title: "Itinerario, viáticos y marca blanca", rules: FIELD_RULES, info: `Los tres vienen encendidos. Un servicio sin duración en el catálogo se supone de ${ops.schedule_default_min ?? 60} minutos al revisar cruces, y un viático que supera el ${ops.cash_advance_cap_pct ?? 100} % del costo previsto pide confirmar el aviso.` },
          { title: "Check-in con QR", rules: CHECKIN_RULES, info: "El servicio en curso viene apagado por defecto: la especificación del escáner (19 §6) no lo exige; la regla OPS-BR-50 lo pide solo para el check-in manual de la app. El escaneo sin conexión viene encendido: usa el modo sin conexión de la app (05 PROC-058) y el servidor resuelve los duplicados al sincronizar. Con la regla R-QR-CHECKIN apagada por la agencia, el escáner y el manifiesto responden 403; si el plan ya no la incluye, los pases emitidos siguen sirviendo." },
        ].map((group) => (
          <div key={group.title}>
            <p className="mt-4 flex items-center gap-1 text-[12.5px] font-semibold text-fg-3">
              {group.title}
              {group.info && <InfoTip>{group.info}</InfoTip>}
            </p>
            <ul className="mt-1.5 grid gap-1.5 sm:grid-cols-2">
              {group.rules.map((rule) => {
                const on = Boolean(ops[rule.key]);
                return (
                  <li key={rule.key} title={rule.hint} className="flex items-center gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
                    <span className={cn("h-2 w-2 flex-none rounded-full", on ? "bg-ok" : "bg-[color-mix(in_srgb,var(--fg-3)_45%,transparent)]")} />
                    <span className={cn("truncate", on ? "text-fg" : "text-fg-3")}>{rule.label}</span>
                  </li>
                );
              })}
            </ul>
          </div>
        ))}
      </SectionCard>
      )}

      {show === "canales" && (
      <SectionCard
        index={5}
        icon={Radio}
        title="Canales de venta y atención"
        updated={sections.channels.updated_at}
        action={
          manage && (
            <EditSection section="channels" version={sections.channels.lock_version} title="Canales" description="Solo puedes activar los canales que incluye tu plan.">
              {data.channels.map((channel) => (
                <ToggleField key={channel.key} label={channel.label} name={channel.key} defaultChecked={channel.enabled} disabled={!channel.allowed} hint={!channel.allowed ? `Disponible desde el plan ${channel.min_plan}.` : channel.integration?.warning ? `${channel.description} ${channel.integration.warning}` : channel.description} />
              ))}
            </EditSection>
          )
        }
      >
        <ul className="grid gap-2 sm:grid-cols-2">
          {data.channels.map((channel) => (
            <li key={channel.key} title={channel.description} className={cn("rounded-[11px] border px-3 py-2 text-[13px] transition-transform duration-200 hover:-translate-y-0.5", channel.enabled ? "border-[color-mix(in_srgb,var(--ok)_30%,transparent)] bg-[color-mix(in_srgb,var(--ok)_6%,var(--surface))]" : "border-line")}>
              <span className="flex items-center justify-between gap-2">
                <span className="truncate">{channel.label}</span>
                {channel.allowed ? <Badge tone={channel.enabled ? "ok" : "mute"}>{channel.enabled ? "Activo" : "Apagado"}</Badge> : <Badge tone="mute">Plan {channel.min_plan}</Badge>}
              </span>
              <ChannelDependency channel={channel} />
              {channel.enabled && channel.integration?.warning && <span className="mt-1 block text-[11.5px] text-warn">{channel.integration.warning}</span>}
            </li>
          ))}
        </ul>
      </SectionCard>
      )}

      {show === "catalogo" && <CatalogSettingsCard section={sections.catalog} manage={manage} />}
    </div>
  );
}

const SITE_PHOTOS_RECOMMENDED = 3;

function CatalogSettingsCard({ section, manage }: { section: SettingsOverview["sections"]["catalog"]; manage: boolean }) {
  const minimum = section?.values.site_min_photos ?? 0;
  const ruleNames = section?.values.dynamic_rule_names_b2b ?? true;
  const limits = section?.values.price_limits_mode ?? "simulador";
  const pricing = { b2b_net_follows_season: section?.values.b2b_net_follows_season ?? true, b2b_pvp_web_rules: section?.values.b2b_pvp_web_rules ?? false, quote_b2b_agency_rules: section?.values.quote_b2b_agency_rules ?? false };
  const marketplace = { commission: section?.values.marketplace_commission_pct ?? 15, creditDays: section?.values.marketplace_credit_days ?? 15 };
  return (
    <SectionCard
      index={5}
      icon={Images}
      title="Catálogo"
      updated={section?.updated_at}
      action={
        manage &&
        section && (
          <EditSection section="catalog" version={section.lock_version} title="Catálogo" description="Reglas del catálogo para publicar en tu sitio web, el widget y el motor de reservas.">
            <TextField
              label="Fotos mínimas para publicar en el sitio"
              name="site_min_photos"
              type="number"
              inputMode="numeric"
              min={0}
              max={10}
              required
              defaultValue={minimum}
              hint={`De 0 a 10. Con 0 no se exige ninguna; aun así, el producto muestra un aviso si tiene menos de ${SITE_PHOTOS_RECOMMENDED} fotos visibles.`}
            />
            <ToggleField label="Mostrar a las agencias aliadas el nombre de la regla de precio" name="dynamic_rule_names_b2b" defaultChecked={ruleNames} hint="Encendido, el portal B2B dice qué regla de precio dinámico cambió el neto, por ejemplo «Última hora (+15 %)». Apagado, solo dice «Ajuste de precio» con el porcentaje." />
            <div className="flex flex-col gap-3 border-t border-line-2 pt-4">
              <p className="text-[13px] font-semibold text-fg">Precios</p>
              <SelectField label="Precio mínimo y máximo de las reglas de precio" name="price_limits_mode" options={PRICE_LIMIT_OPTIONS} defaultValue={limits} hint="Con «Limitar», una cotización, una reserva directa o el portal B2B nunca venden por debajo del mínimo ni por encima del máximo de la regla. El precio escrito a mano no se toca." />
              {PRICING_RULES.map((rule) => (
                <ToggleField key={rule.key} label={rule.label} name={rule.key} defaultChecked={pricing[rule.key]} hint={rule.hint} />
              ))}
            </div>
            <div className="flex flex-col gap-3 border-t border-line-2 pt-4">
              <p className="text-[13px] font-semibold text-fg">Mercado entre agencias</p>
              <TextField label="Comisión sugerida al publicar (%)" name="marketplace_commission_pct" type="number" inputMode="numeric" min={0} max={40} required defaultValue={marketplace.commission} hint="De 0 a 40 %. Es la que aparece al publicar un producto; cada publicación puede tener otra." />
              <TextField label="Días de crédito para tus aliados" name="marketplace_credit_days" type="number" inputMode="numeric" min={0} max={90} required defaultValue={marketplace.creditDays} hint="De 0 a 90. Lo que te debe un aliado que vende a crédito vence el día del viaje más estos días." />
            </div>
          </EditSection>
        )
      }
    >
      <ul className="grid gap-1.5">
        <li className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
          <span className="flex min-w-0 items-center gap-1 text-fg-2">
            <span className="truncate">Fotos mínimas para publicar en el sitio</span>
            <InfoTip label="Fotos mínimas para publicar en el sitio">
              La spec 15 recomienda {SITE_PHOTOS_RECOMMENDED} fotos visibles por producto. Con un mínimo mayor que 0, un producto con menos fotos visibles no se puede publicar en tu sitio web, el widget ni el motor de reservas. No afecta cotizaciones, reservas ni los demás canales. Cada cambio queda en el historial.
            </InfoTip>
          </span>
          <b className="flex-none font-semibold">{minimum === 0 ? "Sin mínimo" : `${minimum} ${minimum === 1 ? "foto" : "fotos"}`}</b>
        </li>
        <li className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
          <span className="flex min-w-0 items-center gap-1 text-fg-2">
            <span className="truncate">Regla de precio en el portal B2B</span>
            <InfoTip label="Regla de precio en el portal B2B">Cuando una regla de precio dinámico sube o baja el neto de una agencia aliada, su portal muestra el ajuste. Puedes mostrar el nombre de la regla, como hasta ahora, o solo «Ajuste de precio» con el porcentaje si prefieres no revelar tu estrategia. Cada cambio queda en el historial.</InfoTip>
          </span>
          <b className="flex-none font-semibold">{ruleNames ? "Con nombre" : "Solo el porcentaje"}</b>
        </li>
        <li className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
          <span className="flex min-w-0 items-center gap-1 text-fg-2">
            <span className="truncate">Precio mínimo y máximo de las reglas</span>
            <InfoTip label="Precio mínimo y máximo de las reglas">Las reglas «Precio mínimo» (como PR-08) y «Precio máximo» de Catálogo › Reglas de precio siempre se ven en el simulador. Si las aplicas a la venta, la cotización, la reserva directa y el portal B2B ajustan el precio por persona al mínimo o al máximo de la regla del producto, canal y moneda. Las reglas con residencia o mínimo de pasajeros solo cuentan en el simulador, y el sitio web cobra su tarifa. La especificación 02 (CAT-BR-42) pide aplicar el mínimo; por defecto queda en el simulador, como hasta ahora.</InfoTip>
          </span>
          <b className="flex-none font-semibold">{limits === "aplicar" ? "Limitan la venta" : "Solo simulador"}</b>
        </li>
        {PRICING_RULES.map((rule) => (
          <li key={rule.key} className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
            <span className="flex min-w-0 items-center gap-1 text-fg-2">
              <span className="truncate">{rule.label}</span>
              <InfoTip label={rule.label}>{rule.hint} Cada cambio queda en el historial.</InfoTip>
            </span>
            <b className="flex-none font-semibold">{pricing[rule.key] ? rule.on : rule.off}</b>
          </li>
        ))}
        <li className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
          <span className="flex min-w-0 items-center gap-1 text-fg-2">
            <span className="truncate">Comisión sugerida en el mercado entre agencias</span>
            <InfoTip label="Comisión sugerida en el mercado entre agencias">La comisión que propones a las agencias que revenden tus productos al publicar en el mercado entre agencias. Cada publicación puede cambiarla y cada alianza guarda la suya. Para entrar, activa «Mercado entre agencias» en Canales. Cada cambio queda en el historial.</InfoTip>
          </span>
          <b className="flex-none font-semibold">{marketplace.commission} %</b>
        </li>
        <li className="flex items-center justify-between gap-2 rounded-[10px] px-2.5 py-1.5 text-[13px] transition-colors hover:bg-surface-2">
          <span className="flex min-w-0 items-center gap-1 text-fg-2">
            <span className="truncate">Crédito para tus aliados del mercado entre agencias</span>
            <InfoTip label="Crédito para tus aliados del mercado entre agencias">Cuando un aliado vende tus productos a crédito, su deuda vence el día del viaje más estos días; con prepago vence 7 días antes del viaje. Queda como cuenta por cobrar en tu agencia y como cuenta por pagar en la suya, con la misma fecha. Se aplica a las ventas nuevas. Cada cambio queda en el historial.</InfoTip>
          </span>
          <b className="flex-none font-semibold">{marketplace.creditDays === 0 ? "Día del viaje" : `${marketplace.creditDays} días`}</b>
        </li>
      </ul>
      <p className="mt-2 px-2.5 text-[12.5px] text-fg-3">Con menos de {SITE_PHOTOS_RECOMMENDED} fotos visibles, la ficha, el asistente de producto y Catálogo › Carruseles muestran un aviso para completarlas.</p>
    </SectionCard>
  );
}

function SequenceFields({ types }: { types: SettingsOverview["sequence_types"] }) {
  const [type, setType] = useState(types[0]?.value ?? "");
  const chosen = types.find((option) => option.value === type);
  const [yearly, setYearly] = useState(chosen?.year_reset ?? false);
  return (
    <>
      <SelectField label="Documento" name="doc_type" options={types.map((option) => ({ value: option.value, label: option.label }))} value={type} onChange={(value) => { setType(value); setYearly(types.find((option) => option.value === value)?.year_reset ?? false); }} />
      <div className="grid grid-cols-[1fr_120px] gap-3">
        <TextField label="Prefijo" name="prefix" required maxLength={30} placeholder="Ej.: OC-" hint="Mayúsculas, números y guiones." icon={<Settings2 size={17} />} />
        <TextField key={type} label="Dígitos" name="pad_width" type="number" min={3} max={10} defaultValue={String(chosen?.pad ?? 5)} />
      </div>
      <TextField label="Primer número" name="next_number" type="number" min={1} defaultValue="1" hint="Si migras desde otro sistema, empieza en el siguiente al último que emitiste." />
      <SwitchField label="Reiniciar cada año" name="year_reset" checked={yearly} onCheckedChange={setYearly} hint="El correlativo vuelve a 1 el 1 de enero." />
    </>
  );
}

export function SequenceCreateAction({ types }: { types: SettingsOverview["sequence_types"] }) {
  if (types.length === 0) return null;
  return (
    <PanelAction<AdminActionState> label="Nueva serie" icon={<Plus size={15} />} variant="primary" size="sm" formId="sequence-create" title="Nueva serie" description="Para documentos internos que aún no tienen correlativo. Las series de comprobantes electrónicos se crean en Facturación." submitLabel="Crear serie" action={createSequence} initial={ADMIN_INITIAL}>
      {() => <SequenceFields types={types} />}
    </PanelAction>
  );
}

export function SequencesTable({ rows, manage, types = [] }: { rows: SettingsSequence[]; manage: boolean; types?: SettingsOverview["sequence_types"] }) {
  const columns: Column<SettingsSequence>[] = [
    { id: "doc", header: "Documento", mobile: "title", cell: (row) => <div><b className="text-[13.5px] font-semibold">{row.label}</b>{row.series !== "default" && <div className="text-[12px] text-fg-3">Serie {row.series}</div>}</div> },
    { id: "prefix", header: "Prefijo", cell: (row) => <span className="font-mono text-[13px]">{row.prefix}</span> },
    { id: "next", header: "Próximo documento", cell: (row) => <span className="rounded-md bg-accent/10 px-2 py-1 font-mono text-[12.5px] font-semibold text-accent">{row.preview}</span> },
    { id: "reset", header: "Reinicio anual", wideOnly: true, cell: (row) => <span className="text-[12.5px] text-fg-3">{row.year_reset ? "Cada año" : "Continuo"}</span> },
    {
      id: "actions",
      header: "",
      align: "right",
      mobile: "detail",
      cell: (row) =>
        manage ? (
          <RowActions>
            <PanelAction<AdminActionState>
              label="Editar"
              icon={<Pencil size={15} />}
              variant="ghost"
              size="sm"
              formId={`sequence-${row.doc_type}-${row.series}`}
              trigger={(open) => <RowIcon tone="edit" label={`Editar serie de ${row.label}`} onClick={open} />}
              title={row.series === "default" ? `Serie de ${row.label}` : `Serie ${row.series} de ${row.label}`}
              description="Los correlativos no se reutilizan ni retroceden: solo puedes avanzarlos, por ejemplo al migrar desde otro sistema."
              submitLabel="Guardar serie"
              action={updateSequence}
              initial={ADMIN_INITIAL}
            >
              {() => (
                <>
                  <input type="hidden" name="doc_type" value={row.doc_type} />
                  <input type="hidden" name="series" value={row.series} />
                  <TextField label="Prefijo" name="prefix" required defaultValue={row.prefix} icon={<Settings2 size={17} />} />
                  <TextField label="Próximo número" name="next_number" type="number" min={row.next} required defaultValue={row.next} hint={`No puede ser menor que ${row.next}.`} />
                </>
              )}
            </PanelAction>
          </RowActions>
        ) : null,
    },
  ];
  const csv = {
    fileName: "series-y-correlativos",
    columns: [
      { header: "Documento", value: (row: SettingsSequence) => row.label },
      { header: "Serie", value: (row: SettingsSequence) => (row.series === "default" ? "" : row.series) },
      { header: "Prefijo", value: (row: SettingsSequence) => row.prefix },
      { header: "Próximo número", value: (row: SettingsSequence) => row.next, type: "number" as const },
      { header: "Próximo documento", value: (row: SettingsSequence) => row.preview },
      { header: "Reinicio anual", value: (row: SettingsSequence) => row.year_reset },
    ],
  };
  return <DataTable screen="admin-series" rows={rows} columns={columns} getKey={(row) => `${row.doc_type}:${row.series}`} entityLabel="series" searchText={(row) => `${row.label} ${row.prefix}`} searchPlaceholder="Buscar documento o prefijo" toolbarEnd={manage ? <SequenceCreateAction types={types} /> : undefined} csv={csv} />;
}
