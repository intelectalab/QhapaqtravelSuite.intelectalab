import { ClipboardList, Users } from "lucide-react";
import type { Metadata } from "next";
import { PageHeader } from "@/components/shell/PageHeader";
import { Button } from "@/components/ui/Button";
import { InfoTip } from "@/components/ui/InfoTip";
import { Notice } from "@/features/operations/OpsBits";
import { SharedDeparturesTable } from "@/features/operations/SharedDepartures";
import { getCollection } from "@/lib/server/resource";
import type { SharedDepartureList, SharedDepartureRow } from "@/lib/shared-departures";

export const metadata: Metadata = { title: "Salidas compartidas" };

export default async function SalidasCompartidasPage() {
  const list = await getCollection<SharedDepartureRow, Omit<SharedDepartureList, "items">>("/ops/shared-departures", "No pudimos cargar las salidas compartidas.");

  if (!list) {
    return <PageHeader title="Salidas compartidas" subtitle="Tu rol no tiene acceso a esta sección." />;
  }

  const data: SharedDepartureList = { ...list.meta, items: list.items };

  return (
    <>
      <PageHeader
        title="Salidas compartidas"
        subtitle="Un tour o traslado compartido con varias reservas: un vehículo, un guía y una sola lista de pasajeros."
        info={<InfoTip>Al confirmar una reserva con un producto de modalidad Compartido, su servicio se une a la salida abierta del mismo producto, fecha y hora, o crea una nueva. Los servicios privados se asignan como siempre, uno por reserva.</InfoTip>}
        actions={
          <Button href="/operaciones/ordenes" variant="secondary" icon={<ClipboardList size={16} />} iconOnlyOnMobile label="Órdenes">
            Órdenes
          </Button>
        }
      />

      {data.kpis.over_capacity > 0 && (
        <Notice tone="warn" icon={<Users size={16} />}>
          <b className="font-semibold">{data.kpis.over_capacity === 1 ? "Una salida supera el aforo de su vehículo." : `${data.kpis.over_capacity} salidas superan el aforo de su vehículo.`}</b> Ábrela para dividirla o cambiar a un vehículo mayor.
        </Notice>
      )}

      <SharedDeparturesTable data={data} />
    </>
  );
}
