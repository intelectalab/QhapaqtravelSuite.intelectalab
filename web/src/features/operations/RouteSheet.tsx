"use client";

import { MapPin } from "lucide-react";
import { Button } from "@/components/ui/Button";
import { DownloadButton } from "@/components/ui/DownloadButton";
import { InfoTip } from "@/components/ui/InfoTip";
import { TextField } from "@/components/ui/TextField";
import { TimeField } from "@/components/ui/TimeField";
import { PICKUP_SOURCE, type Pickup } from "@/lib/operations";
import { ConfirmNote, OpsStep } from "./OpsStep";

export function RouteSheetButton({ href, label = "Hoja de ruta", iconOnly = false }: { href: string; label?: string; iconOnly?: boolean }) {
  return <DownloadButton href={href} label={label} size={iconOnly ? "sm" : "md"} variant={iconOnly ? "ghost" : "secondary"} iconOnly={iconOnly} iconOnlyOnMobile />;
}

export function PickupSummary({ pickup }: { pickup: Pickup }) {
  const resolved = pickup.resolved;
  const point = pickup.point ?? resolved?.point ?? null;
  const time = pickup.time ?? resolved?.time ?? null;
  if (!point) return null;
  return (
    <span className="inline-flex min-w-0 items-center gap-1 text-[12px] text-fg-2">
      <MapPin size={12} className="flex-none text-[var(--tint)]" />
      <span className="truncate">
        Recojo {time ? `${time} · ` : ""}
        {point}
      </span>
      <InfoTip label="Origen del punto de recojo">{pickup.point ? PICKUP_SOURCE.operaciones : PICKUP_SOURCE[resolved?.source ?? "pendiente"]}. La hoja de ruta agrupa a los pasajeros por este punto y los ordena por hora.</InfoTip>
    </span>
  );
}

export function PickupAction({ assignmentId, reservation, pickup }: { assignmentId: string; reservation: string; pickup: Pickup }) {
  return (
    <OpsStep
      step="assignment_pickup"
      target={assignmentId}
      label="Recojo"
      icon={<MapPin size={16} />}
      title="Punto y hora de recojo"
      description={`Reserva ${reservation}`}
      submitLabel="Guardar recojo"
      successToast="Recojo actualizado."
      trigger={(open) => (
        <Button variant="ghost" size="sm" icon={<MapPin size={15} />} iconOnly onClick={open} label={`Recojo de la reserva ${reservation}`}>
          Recojo
        </Button>
      )}
    >
      <ConfirmNote>
        {pickup.resolved && !pickup.point
          ? `Hoy se toma «${pickup.resolved.point}» (${PICKUP_SOURCE[pickup.resolved.source].toLowerCase()}). Escribe otro punto solo si cambia.`
          : "Déjalo vacío para usar el hotel o el punto que indicó el cliente, o el punto de encuentro de la salida."}
      </ConfirmNote>
      <TextField label="Hotel o punto de recojo" name="pickup_point" maxLength={200} defaultValue={pickup.point ?? ""} hint="Escríbelo como lo conoce el conductor; no se traduce en los documentos." />
      <TextField label="Dirección" name="pickup_address" maxLength={200} defaultValue={pickup.address ?? ""} />
      <TimeField label="Hora de recojo" name="pickup_time" defaultValue={pickup.time} hint="Vacía, se usa la hora del servicio." />
    </OpsStep>
  );
}
