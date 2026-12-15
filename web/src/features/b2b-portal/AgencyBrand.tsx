"use client";

import { ImageUp, Mail, Palette, Phone, Siren, Stamp } from "lucide-react";
import Image from "next/image";
import { useState } from "react";
import { saveBrand } from "@/app/(agencia)/agencia/actions";
import { FilePicker } from "@/components/ui/FilePicker";
import { InfoTip } from "@/components/ui/InfoTip";
import { PanelAction, type PanelActionState } from "@/components/ui/PanelAction";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { ColorRole } from "@/features/admin/Branding";
import { EmptyLine, SectionCard } from "@/features/portal/PortalUi";
import type { AgencyBrand } from "@/lib/b2b-portal";

const initial: PanelActionState = { message: null, done: false };

const PRESETS = ["#0f766e", "#1d4ed8", "#023577", "#6d28d9", "#b3263e", "#c2410c", "#1f2937"];

function BrandForm({ brand }: { brand: AgencyBrand }) {
  const [color, setColor] = useState(brand.color ?? "#0f766e");
  const [newLogo, setNewLogo] = useState(false);
  const [removeLogo, setRemoveLogo] = useState(false);
  return (
    <PanelAction label="Editar marca" icon={<Palette size={15} />} formId="marca-blanca" title="Tu marca en los documentos" description="Así ve tu pasajero el itinerario y los vouchers que descargas con tu marca." submitLabel="Guardar marca" action={saveBrand} initial={initial} successToast="Marca guardada.">
      {(state) => (
        <>
          <TextField label="Nombre de tu marca" name="name" minLength={2} maxLength={120} defaultValue={brand.name ?? ""} placeholder={brand.fallback_name} hint="Vacío: se usa la razón social de tu convenio." />
          <input type="hidden" name="color" value={color} />
          <ColorRole role={{ key: "brand", label: "Color de cabecera", hint: "Banda superior y títulos del PDF.", presets: PRESETS }} value={color} onChange={setColor} disabled={false} />
          <div className="grid grid-cols-2 gap-3">
            <TextField label="Teléfono" name="phone" maxLength={40} defaultValue={brand.phone ?? ""} icon={<Phone size={16} />} placeholder="+51 984 000 111" />
            <TextField label="Correo" name="email" type="email" maxLength={150} defaultValue={brand.email ?? ""} icon={<Mail size={16} />} placeholder="reservas@tuagencia.com" />
          </div>
          <TextField label="Teléfono de emergencias" name="emergency_phone" maxLength={40} defaultValue={brand.emergency_phone ?? ""} icon={<Siren size={16} />} hint="Vacío: el pasajero ve la línea de asistencia en destino, sin nombre de empresa." />
          {brand.logo && !newLogo && <SwitchField label="Quitar el logo actual" name="remove_logo" checked={removeLogo} onCheckedChange={setRemoveLogo} />}
          <SwitchField label={brand.logo ? "Subir otro logo" : "Subir tu logo"} name="logo_toggle" checked={newLogo} onCheckedChange={setNewLogo} />
          {newLogo && <FilePicker label="Logo" name="logo" accept="image/png,image/jpeg" formats="PNG o JPG" maxKb={1024} />}
          {state.message && <p className="text-[13px] font-medium text-bad">{state.message}</p>}
        </>
      )}
    </PanelAction>
  );
}

export function AgencyBrandCard({ brand }: { brand: AgencyBrand | null }) {
  if (!brand) return null;
  return (
    <SectionCard
      icon={Stamp}
      title="Tu marca en los documentos"
      aside={brand.enabled ? <BrandForm brand={brand} /> : undefined}
    >
      <p className="mb-3 flex items-center gap-1.5 text-[12.5px] text-fg-3">
        Itinerario y vouchers con tu nombre, logo y color.
        <InfoTip>Descárgalos desde cada reserva. Salen sin los datos de la agencia que opera el servicio; los códigos de reserva y de verificación se mantienen.</InfoTip>
      </p>
      {!brand.enabled ? (
        <EmptyLine>La agencia que opera tus servicios no ofrece documentos con tu marca por ahora.</EmptyLine>
      ) : (
        <div className="lift overflow-hidden rounded-tile border border-line">
          <div className="flex items-center gap-3 px-4 py-3 text-white" style={{ background: brand.color ?? "#0f766e" }}>
            {brand.logo ? <Image src={brand.logo} alt="" unoptimized width={240} height={64} className="h-8 w-auto max-w-[120px] rounded bg-white/90 object-contain p-0.5" /> : <ImageUp size={18} />}
            <b className="truncate text-[14px]">{brand.name ?? brand.fallback_name}</b>
          </div>
          <dl className="grid gap-1 px-4 py-3 text-[12.5px] text-fg-2">
            <div className="flex justify-between gap-3"><dt className="text-fg-3">Teléfono</dt><dd>{brand.phone ?? "—"}</dd></div>
            <div className="flex justify-between gap-3"><dt className="text-fg-3">Correo</dt><dd className="truncate">{brand.email ?? "El de reservas del convenio"}</dd></div>
            <div className="flex justify-between gap-3"><dt className="text-fg-3">Emergencias</dt><dd>{brand.emergency_phone ?? "Asistencia en destino"}</dd></div>
          </dl>
        </div>
      )}
    </SectionCard>
  );
}
