"use client";

import { MessageSquarePlus, Pencil } from "lucide-react";
import { useState } from "react";
import { saveAssistantPack } from "@/app/plataforma/(consola)/planes/actions";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import { InfoTip } from "@/components/ui/InfoTip";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { TintCardTitle } from "@/components/ui/Tinted";
import { formatMoney, formatNumber } from "@/lib/format";
import type { AssistantRequestPack } from "@/lib/platform";
import { toneStyle } from "@/lib/tone";
import { ConsoleAction } from "./ConsoleAction";

const TONES = ["t1", "t2", "t3"] as const;

function PackEditor({ pack }: { pack: AssistantRequestPack }) {
  const [active, setActive] = useState(pack.active);
  return (
    <ConsoleAction
      id={`assistant-pack-${pack.plan_code}`}
      label={`Editar el paquete de ${pack.plan_name}`}
      icon={<Pencil size={15} />}
      rowTone="edit"
      title={`Paquete extra de pedidos · ${pack.plan_name}`}
      description="Lo compra quien administra la suscripción de la agencia cuando se acaba el cupo del mes. Los pedidos extra valen solo para el mes en que se compran."
      submitLabel="Guardar"
      action={saveAssistantPack}
      fields={{ plan: pack.plan_code }}
    >
      <TextField label="Pedidos del paquete" name="requests" type="number" min={10} max={10000} required defaultValue={pack.requests} hint={pack.monthly_quota === null ? "El plan no tiene tope mensual." : `El plan trae ${formatNumber(pack.monthly_quota)} pedidos al mes.`} />
      <TextField label="Precio sin IGV (S/)" name="price" type="number" min={0.01} step="0.01" required defaultValue={pack.price} />
      <SwitchField label="A la venta" name="active" checked={active} onCheckedChange={setActive} hint="Mientras esté apagado, el aviso de cupo agotado no ofrece el paquete." />
    </ConsoleAction>
  );
}

export function AssistantPacksCard({ packs }: { packs: AssistantRequestPack[] }) {
  return (
    <div className="mt-5" data-testid="assistant-request-packs">
    <Card>
      <TintCardTitle
        icon={MessageSquarePlus}
        title="Paquete extra de pedidos del asistente"
        aside={
          <InfoTip>
            Pedidos adicionales del asistente de IA de ventas (spec 19 SC-02) para cuando una agencia agota el cupo del mes. Son distintos de los créditos de Contenido con IA. Vienen apagados: mientras no se pongan a la venta, el aviso de cupo agotado solo dice que el cupo se renueva el 1 del mes. Cada cambio queda en la auditoría.
          </InfoTip>
        }
      />
      <ul className="grid gap-3 md:grid-cols-3">
        {packs.map((pack, index) => (
          <li key={pack.plan_code} style={toneStyle(TONES[index % TONES.length])} className="lift group rounded-tile border border-[color-mix(in_srgb,var(--tint)_22%,transparent)] bg-[color-mix(in_srgb,var(--tint)_6%,var(--surface))] p-4">
            <div className="flex items-start justify-between gap-2">
              <span>
                <b className="block text-[14px] font-semibold">{pack.plan_name}</b>
                <Badge tone={pack.active ? "ok" : "mute"}>{pack.active ? "A la venta" : "Apagado"}</Badge>
              </span>
              <PackEditor pack={pack} />
            </div>
            <p className="mt-3 text-[26px] font-bold leading-none tracking-[-0.02em] text-[var(--tint)]">{formatNumber(pack.requests)}</p>
            <p className="text-[12.5px] text-fg-2">pedidos por {formatMoney(pack.price, pack.currency)} + IGV</p>
          </li>
        ))}
      </ul>
    </Card>
    </div>
  );
}
