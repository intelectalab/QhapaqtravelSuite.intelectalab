import { BedDouble, Building2, ClipboardList, ShieldAlert, Ticket, Truck } from "lucide-react";
import { StatusBadge } from "@/components/ui/Badge";
import type { Figure } from "./AttentionList";
import { WeekAhead } from "./WeekAhead";
import type { HomeBlock } from "./HomeBoard";
import type { OperationsData } from "@/lib/dashboard";
import { statusLabel } from "@/lib/tone";
import { DepartureList, IncidentList, MaybeLink, PanelCard, PanelLink, RowList, ServicesTable, shortDate, type CanOpen } from "./DashboardBlocks";
import { plural } from "./panelFormat";

export function operationsFigures({ kpis }: OperationsData): Figure[] {
  return [
    { label: "Servicios hoy y mañana", value: kpis.soon.services, note: plural(kpis.soon.pax, "pasajero", "pasajeros"), href: "/operaciones/calendario", info: <p>Servicios con proveedor, no cancelados, de reservas vigentes, con fecha hoy o mañana.</p> },
    { label: "Sin confirmar", value: kpis.unconfirmed.services, note: plural(kpis.unconfirmed.providers, "proveedor", "proveedores"), href: "/operaciones/ordenes", info: <p>Servicios próximos solicitados, pendientes o rechazados por el proveedor.</p> },
    { label: "Por asignar", value: kpis.assignments.pending, note: `${kpis.assignments.within3} en 3 días o menos`, href: "/operaciones/asignaciones", info: <p>Asignaciones de órdenes operativas abiertas que aún no tienen guía, conductor o vehículo confirmados.</p> },
    { label: "Vouchers por emitir", value: kpis.vouchers.to_issue, note: "Servicios confirmados", href: "/operaciones/vouchers", info: <p>Servicios próximos confirmados por el proveedor que todavía no tienen un voucher vigente. Los de fechas pasadas se ven en Vouchers.</p> },
    { label: "Incidencias abiertas", value: kpis.incidents.open, note: kpis.incidents.by_severity.map((row) => `${row.count} ${statusLabel(row.severity).toLowerCase()}`).join(", ") || "Ninguna", href: "/operaciones/incidencias", info: <p>Incidencias que no están resueltas ni cerradas, por severidad.</p> },
  ];
}

export function operationsBlocks(data: OperationsData, can: CanOpen): HomeBlock[] {
  const resources = new Map(data.soon.map((row) => [row.id, row]));
  return [
{ id: "week", title: "Salidas de los próximos 7 días", about: "Cada día con sus viajes, asientos vendidos y guía.", wide: true, node: <WeekAhead today={data.today} rows={data.departures} can={can} /> },
{ id: "soon", title: "Servicios de hoy y mañana", about: "Con su proveedor, guía y movilidad.", wide: true, node: (
<PanelCard icon={ClipboardList} title="Servicios de hoy y mañana" aside={<PanelLink href="/operaciones/ordenes" can={can}>Órdenes</PanelLink>}>
          <ServicesTable
            rows={data.soon}
            can={can}
            empty="No hay servicios hoy ni mañana."
            extra={{
              header: "Asignación",
              cell: (row) => {
                const item = resources.get(row.id);
                const assignment = item?.assignment;
                if (!assignment) {
                  return item?.order ? (
                    <MaybeLink href={`/operaciones/ordenes/${item.order}`} can={can} className="text-[12.5px] text-warn">
                      Sin asignar
                    </MaybeLink>
                  ) : (
                    <span className="text-[12.5px] text-warn">Sin orden</span>
                  );
                }
                const people = [assignment.guide, assignment.driver, assignment.vehicle].filter(Boolean).join(" · ");
                return (
                  <span className="flex flex-col gap-0.5">
                    <StatusBadge status={assignment.status} />
                    <span className={people ? "text-[12px] text-fg-3" : "text-[12px] text-warn"}>{people || "Sin recursos"}</span>
                  </span>
                );
              },
            }}
          />
        </PanelCard>
) },
{ id: "assignments", title: "Asignaciones pendientes", about: "Servicios a los que les falta guía, conductor o vehículo.", node: (
<PanelCard icon={Truck} title="Asignaciones pendientes" aside={<PanelLink href="/operaciones/asignaciones" can={can}>Asignaciones</PanelLink>}>
          <RowList
            empty="No hay asignaciones pendientes."
            items={data.assignments.map((row, index) => ({
              key: `${row.order}-${index}`,
              icon: Truck,
              tone: "warn",
              title: row.service,
              detail: `${shortDate(row.date)}${row.time ? ` ${row.time}` : ""} · ${row.order}${row.missing.length ? ` · falta ${row.missing.join(", ")}` : ""}`,
            }))}
          />
        </PanelCard>
) },
{ id: "unconfirmed", title: "Sin confirmar por proveedor", about: "A quién hay que llamar.", node: (
<PanelCard icon={Building2} title="Sin confirmar por proveedor">
          <RowList
            empty="Todos los servicios próximos están confirmados."
            items={data.unconfirmed.map((group) => ({
              key: group.provider,
              icon: Building2,
              tone: "sun",
              title: group.provider,
              detail: group.items.map((item) => `${item.reservation} · ${shortDate(item.date)} · ${item.name}`).join(" / "),
              aside: <span className="font-mono text-fg-2">{group.total}</span>,
            }))}
          />
        </PanelCard>
) },
{ id: "departures", title: "Salidas y cupos", about: "La lista completa, más allá de esta semana.", extra: true, node: (
<DepartureList rows={data.departures} can={can} />
) },
{ id: "incidents", title: "Incidencias abiertas", about: "Problemas en ruta sin resolver.", node: (
<IncidentList rows={data.incidents} can={can} icon={ShieldAlert} />
) },
{ id: "vouchers", title: "Vouchers por emitir", about: "Servicios confirmados sin voucher.", extra: true, node: (
<PanelCard icon={Ticket} title="Vouchers por emitir" aside={<PanelLink href="/operaciones/vouchers" can={can}>Vouchers</PanelLink>}>
          <RowList
            empty="Todos los servicios confirmados tienen voucher."
            items={data.vouchers.map((row) => ({ key: row.id, icon: Ticket, tone: "info", title: row.name, detail: [shortDate(row.date), row.reservation, row.provider].filter(Boolean).join(" · ") }))}
          />
        </PanelCard>
) },
{ id: "arrivals", title: "Llegadas a hotel en 7 días", about: "Habitaciones y fechas de ingreso.", extra: true, node: (
<PanelCard icon={BedDouble} title="Llegadas a hotel en 7 días" aside={<PanelLink href="/operaciones/rooming" can={can}>Habitaciones</PanelLink>}>
          <RowList
            empty="No hay llegadas a hotel en los próximos 7 días."
            items={data.arrivals.map((row) => ({
              key: `${row.reservation}-${row.check_in}`,
              icon: BedDouble,
              tone: "t3",
              title: row.hotel ?? "Hotel",
              detail: `${shortDate(row.check_in)} al ${shortDate(row.check_out)} · ${plural(row.rooms, "habitación", "habitaciones")} · ${row.reservation}${row.hotel_confirmed ? " · el hotel acusó recibo" : ""}`,
              aside: <StatusBadge status={row.status} />,
            }))}
          />
        </PanelCard>
) },
  ];
}
