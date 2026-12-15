import { Bus, Coins, MapPin, Truck, TriangleAlert, Users, UsersRound } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { cache } from "react";
import { PageHeader } from "@/components/shell/PageHeader";
import { Badge, StatusBadge } from "@/components/ui/Badge";
import { MiniTable } from "@/components/ui/MiniTable";
import { TabbedCard } from "@/components/ui/RouteTabs";
import { TintTile, ToneScope } from "@/components/ui/Tinted";
import { Notice } from "@/features/operations/OpsBits";
import { PickupAction, PickupSummary, RouteSheetButton } from "@/features/operations/RouteSheet";
import { SharedAssignAction, SharedEditAction, SharedMoveAction, SharedQuickActions, SharedSplitAction } from "@/features/operations/SharedDepartures";
import { formatDate, formatDateTime, formatMoney } from "@/lib/format";
import { getResource } from "@/lib/server/resource";
import { SHARED_LIVE, sharedHref, type SharedDepartureDetail } from "@/lib/shared-departures";
import { statusLabel, statusTone } from "@/lib/tone";

const getDeparture = cache(async (code: string) => (await getResource<SharedDepartureDetail>(`/ops/shared-departures/${encodeURIComponent(code)}`, "No pudimos cargar la salida compartida.")) ?? notFound());

export async function generateMetadata({ params }: PageProps<"/operaciones/salidas-compartidas/[code]">): Promise<Metadata> {
  const { code } = await params;
  return { title: (await getDeparture(code)).label };
}

export default async function SalidaCompartidaPage({ params, searchParams }: PageProps<"/operaciones/salidas-compartidas/[code]">) {
  const [{ code }, { seccion }] = await Promise.all([params, searchParams]);
  const departure = await getDeparture(code);
  const live = SHARED_LIVE.includes(departure.status);
  const editable = live && departure.options !== null;
  const costs = departure.shared_cost !== undefined;
  const base = sharedHref(departure.code);
  const section = seccion === "reservas" ? "reservas" : "pasajeros";
  const members = departure.members.filter((member) => member.status !== "cancelada");
  const checked = departure.roster.filter((passenger) => passenger.checked_at).length;

  return (
    <ToneScope tone={statusTone(departure.status)}>
      <PageHeader
        back={{ href: "/operaciones/salidas-compartidas", label: "Salidas compartidas" }}
        jump={false}
        leading={
          <span className="grid h-14 w-14 place-items-center rounded-2xl bg-[var(--tint)] text-white shadow-[0_10px_24px_-12px_var(--tint)]">
            <UsersRound size={24} />
          </span>
        }
        title={departure.label}
        info={
          <span className="ml-2 flex-none">
            <StatusBadge status={departure.status} label={departure.status_label} />
          </span>
        }
        subtitle={`${departure.code} · ${formatDate(departure.date, "long")}${departure.time ? ` · ${departure.time}` : ""}${departure.language_label ? ` · ${departure.language_label}` : ""}`}
        actions={
          <div className="flex flex-wrap items-center justify-end gap-2">
            <RouteSheetButton href={`${base}/hoja-de-ruta`} />
            {editable && departure.options && (
              <>
                <SharedQuickActions departure={departure} />
                <SharedSplitAction departure={departure} />
                <SharedEditAction departure={departure} costs={costs} />
                <SharedAssignAction departure={departure} options={departure.options} />
              </>
            )}
          </div>
        }
      />

      {live && departure.over_capacity && (
        <Notice tone="warn" icon={<Bus size={16} />}>
          <b className="font-semibold">La salida supera el aforo del vehículo por {departure.seats_taken - (departure.capacity ?? 0)} pasajeros.</b> Divídela o reasígnala a un vehículo mayor; el sistema avisa pero no bloquea.
        </Notice>
      )}

      {live && departure.below_min && departure.seats_taken > 0 && (
        <Notice tone="info" icon={<TriangleAlert size={16} />}>
          <b className="font-semibold">Faltan {departure.min_pax - departure.seats_taken} pasajeros para el mínimo de {departure.min_pax}.</b> Si no se completa, decide antes de la hora de corte si se opera, se fusiona o se reprograma.
        </Notice>
      )}

      {departure.warnings_ack?.items && departure.warnings_ack.items.length > 0 && (
        <Notice tone="mute" icon={<TriangleAlert size={16} />}>
          <b className="font-semibold">Advertencias asumidas al asignar{departure.warnings_ack.at ? ` el ${formatDateTime(departure.warnings_ack.at, false)}` : ""}:</b> {departure.warnings_ack.items.join(" ")}
        </Notice>
      )}

      <section className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <TintTile icon={Users} label="Pasajeros" value={departure.capacity === null ? departure.seats_taken : `${departure.seats_taken} de ${departure.capacity}`} note={`Mínimo ${departure.min_pax}`} info="Suma de los pasajeros de las reservas activas en la salida, frente a los asientos del vehículo asignado y al mínimo del producto." />
        <TintTile icon={UsersRound} label="Reservas" value={departure.reservations} note={`${checked} de ${departure.roster.length} con check-in`} info="Reservas confirmadas que comparten esta salida. El check-in se marca desde la app del guía o del conductor." />
        <TintTile icon={Truck} label="Recursos" value={departure.guide?.name ?? "Sin guía"} note={[departure.driver?.name, departure.vehicle?.name].filter(Boolean).join(" · ") || "Sin conductor ni vehículo"} info="Guía, conductor y vehículo asignados una vez a la salida; todas sus reservas los heredan." />
        {costs ? (
          <TintTile icon={Coins} label="Costo compartido" value={formatMoney(departure.shared_cost ?? "0", departure.cost_currency)} note="Repartido por pasajeros" info="Costo de vehículo y guía de toda la salida. La rentabilidad de cada reserva suma la parte que le toca según sus pasajeros." />
        ) : (
          <TintTile icon={MapPin} label="Punto de encuentro" value={departure.meeting_point ?? "Por definir"} info="Punto de encuentro de la salida; lo ve el guía o el conductor en la app." />
        )}
      </section>

      <TabbedCard
        active={section === "pasajeros" ? base : `${base}?seccion=reservas`}
        tabs={[
          { href: base, label: "Lista de pasajeros", count: departure.roster.length },
          { href: `${base}?seccion=reservas`, label: "Reservas", count: members.length },
        ]}
      >
        {section === "pasajeros" ? (
          departure.roster.length === 0 ? (
            <p className="text-[13px] text-fg-3">La salida todavía no tiene pasajeros registrados.</p>
          ) : (
            <MiniTable head={["Pasajero", "Reserva", "Tipo", "Nacionalidad", "Dieta o salud", "Check-in"]}>
              {departure.roster.map((passenger) => (
                <tr key={passenger.id}>
                  <td>
                    <span className="font-medium">{passenger.name}</span>
                    {passenger.lead && (
                      <span className="ml-2">
                        <Badge tone="accent" dot={false}>Titular</Badge>
                      </span>
                    )}
                    {passenger.phone && <span className="block text-xs text-fg-3">{passenger.phone}</span>}
                  </td>
                  <td className="font-mono">{passenger.reservation}</td>
                  <td>{passenger.type}</td>
                  <td>{passenger.nationality ?? "—"}</td>
                  <td>{passenger.diet ?? "—"}</td>
                  <td>{passenger.checked_at ? formatDateTime(passenger.checked_at, false) : <span className="text-fg-3">Pendiente</span>}</td>
                </tr>
              ))}
            </MiniTable>
          )
        ) : (
          <MiniTable head={["Reserva", "Servicio", "Recojo", "Pasajeros", "Estado", ...(costs ? ["Parte del costo"] : []), ""]} align={["left", "left", "left", "right", "left", ...(costs ? (["right"] as const) : []), "right"]}>
            {departure.members.map((member) => (
              <tr key={member.assignment_id}>
                <td>
                  <Link href={`/reservas/${member.reservation.code}`} className="font-semibold hover:underline">
                    {member.reservation.code}
                  </Link>
                  <span className="block text-xs text-fg-3">{member.reservation.client}</span>
                </td>
                <td>
                  <Link href={`/operaciones/ordenes/${member.order_code}`} className="hover:underline">
                    {member.service_code}
                  </Link>
                  <span className="block text-xs text-fg-3">{member.order_code}</span>
                </td>
                <td className="max-w-[260px]">{member.pickup ? <PickupSummary pickup={member.pickup} /> : "—"}</td>
                <td className="text-right">{member.pax}</td>
                <td>
                  <StatusBadge status={member.status} label={statusLabel(member.status)} />
                </td>
                {costs && <td className="text-right">{formatMoney(member.cost_share ?? "0", departure.cost_currency)}</td>}
                <td className="text-right">
                  <span className="inline-flex items-center gap-1">
                    {live && member.pickup && !["cancelada", "completada"].includes(member.status) && <PickupAction assignmentId={member.assignment_id} reservation={member.reservation.code} pickup={member.pickup} />}
                    {editable && member.status !== "cancelada" && <SharedMoveAction departure={departure} member={member} />}
                  </span>
                </td>
              </tr>
            ))}
          </MiniTable>
        )}
      </TabbedCard>
    </ToneScope>
  );
}
