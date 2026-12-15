"use client";

import { BedDouble, CalendarX2, KeyRound, Lock, Scale, ShieldCheck, Search, type LucideIcon } from "lucide-react";
import { useProduct } from "@/components/shell/BrandMark";
import { saveTravelInventory, testTravelInventory } from "@/app/plataforma/(consola)/integraciones/inventario-de-terceros/actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { FieldList } from "@/components/ui/Details";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction } from "@/components/ui/PanelAction";
import { SelectField } from "@/components/ui/SelectField";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { EditSection, SectionCard } from "@/features/admin/Settings";
import { ADMIN_INITIAL, type AdminActionState } from "@/lib/admin";
import { formatDateTime } from "@/lib/format";
import type { Tone } from "@/lib/tone";
import type { TravelInventorySummary } from "@/lib/travel-inventory";

const STATUS: Record<TravelInventorySummary["status"], { label: string; tone: Tone }> = {
  lista: { label: "Lista", tone: "ok" },
  sin_probar: { label: "Sin probar", tone: "warn" },
  con_error: { label: "Con error", tone: "bad" },
  sin_clave: { label: "Sin claves", tone: "mute" },
};

const FEATURES: { icon: LucideIcon; label: string; text: string }[] = [
  { icon: Search, label: "Búsqueda en la cotización", text: "Disponibilidad y tarifa neta de hoteles no contratados, junto al inventario propio." },
  { icon: Lock, label: "Revalidación y emisión", text: "Antes de retener se revalida el precio; al convertir en reserva se confirma con el proveedor." },
  { icon: CalendarX2, label: "Anulación con políticas", text: "Al anular la reserva se cancela con el proveedor y su penalidad queda como cuenta por pagar." },
  { icon: Scale, label: "Conciliación diaria", text: "Compara el costo de cada reserva con lo que confirma el proveedor." },
];

function InventoryFields({ inventory }: { inventory: TravelInventorySummary }) {
  return (
    <>
      <div className="grid gap-3 sm:grid-cols-2">
        <SelectField label="Proveedor" name="provider" options={inventory.providers} defaultValue={inventory.provider} />
        <SelectField label="Entorno" name="environment" options={inventory.environments} defaultValue={inventory.environment} hint="Pruebas usa el entorno de pruebas del proveedor: no genera reservas reales." />
      </div>
      {inventory.credentials.map((credential) => (
        <TextField
          key={credential.field}
          label={credential.label}
          name={credential.field}
          type="password"
          revealable
          maxLength={120}
          autoComplete="new-password"
          spellCheck={false}
          icon={<KeyRound size={17} />}
          placeholder={credential.set ? `Guardado (${credential.hint}). Escribe uno nuevo para cambiarlo.` : "Pega el valor que muestra el proveedor"}
          hint={credential.field === "api_key" ? "developer.hotelbeds.com → tu cuenta. Se guarda cifrada y la probamos antes de guardarla." : undefined}
        />
      ))}
      <TextField label="Vigencia de cada oferta (min)" name="offer_minutes" type="number" min={5} max={180} defaultValue={String(inventory.offer_minutes)} hint={`Por defecto ${inventory.defaults.offer_minutes} min. Pasado ese tiempo la oferta se vuelve a revalidar.`} />
    </>
  );
}

function TestInventory({ inventory }: { inventory: TravelInventorySummary }) {
  const ready = inventory.credentials.every((credential) => credential.set);
  return (
    <PanelAction<AdminActionState>
      label="Probar"
      formId="travel-inventory-test"
      title={`Probar la conexión con ${inventory.provider_label}`}
      description="Consultamos el estado del servicio con las claves guardadas. No crea reservas."
      submitLabel="Probar ahora"
      action={testTravelInventory}
      initial={ADMIN_INITIAL}
      trigger={(open) => (
        <Button variant="secondary" size="sm" icon={<ShieldCheck size={15} />} onClick={open} disabled={!ready}>
          Probar
        </Button>
      )}
    >
      {() => <p className="text-[13px] text-fg-2">La prueba usa el entorno de {inventory.environment_label.toLowerCase()}.</p>}
    </PanelAction>
  );
}

export function TravelInventoryCard({ inventory }: { inventory: TravelInventorySummary }) {
  const product = useProduct();
  const status = STATUS[inventory.status];

  return (
    <div className="grid gap-5 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
      <SectionCard
        index={0}
        icon={BedDouble}
        title="Inventario de terceros"
        updated={inventory.checked_at}
        action={
          <EditSection section="travel_inventory" version={0} action={saveTravelInventory} title="Conexión con el banco de camas" description={`Una sola cuenta de ${product.name} con el proveedor atiende a todas las agencias. Cada agencia aplica su propio margen.`}>
            <InventoryFields inventory={inventory} />
          </EditSection>
        }
      >
        <FieldList
          fields={[
            { label: "Estado", value: <Badge tone={status.tone}>{status.label}</Badge> },
            { label: "Proveedor", value: inventory.provider_label },
            { label: "Entorno", value: inventory.environment_label },
            ...inventory.credentials.map((credential) => ({ label: credential.label, value: credential.set ? <span className="font-mono text-[12.5px]">{credential.hint}</span> : "Sin configurar" })),
            { label: "Vigencia de las ofertas", value: `${inventory.offer_minutes} min` },
            { label: "Última prueba", value: inventory.checked_at ? <span className={inventory.check_status === "ok" ? "text-ok" : "text-bad"}>{`${inventory.check_status === "ok" ? "Correcta" : "Falló"} · ${formatDateTime(inventory.checked_at)}`}</span> : "—" },
          ]}
        />
        {inventory.check_status === "error" && inventory.check_message && <p className="mt-3 rounded-xl bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] px-3.5 py-2.5 text-[12.5px] text-bad">{inventory.check_message}</p>}
        {!inventory.driver_active && (
          <p className="mt-3 rounded-xl bg-surface-2 px-3.5 py-2.5 text-[12.5px] text-fg-2">
            El servidor todavía usa el inventario de prueba. Para usar {inventory.provider_label}, el equipo técnico define TRAVEL_INVENTORY_PROVIDER={inventory.provider} en el servidor.
          </p>
        )}
        <div className="mt-3 flex justify-end">
          <TestInventory inventory={inventory} />
        </div>
      </SectionCard>
      <Card className="lift">
        <TintCardTitle icon={BedDouble} title="Qué usa esta conexión" aside={<InfoTip>Se envían al proveedor solo el destino, las fechas, la ocupación y el titular de la reserva. Las claves se guardan cifradas y cada cambio queda en la auditoría.</InfoTip>} />
        <ul className="mt-1 grid gap-2">
          {FEATURES.map((feature) => (
            <li key={feature.label} className="group flex items-start gap-3 rounded-xl border border-line-2 p-3 transition hover:border-line hover:bg-surface-2">
              <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-surface-2 text-accent transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-110">
                <feature.icon size={16} />
              </span>
              <span className="min-w-0">
                <span className="block text-[13px] font-semibold">{feature.label}</span>
                <span className="block text-[12.5px] text-fg-2">{feature.text}</span>
              </span>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  );
}
