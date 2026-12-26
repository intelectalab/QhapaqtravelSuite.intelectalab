import type { SelectOption } from "@/components/ui/Select";
import type { Pickup, ResourceOptions } from "@/lib/operations";

export interface SharedDepartureRow {
  code: string;
  lock_version: number;
  label: string;
  product: { code: string; name: string };
  kind: "tour" | "traslado";
  date: string;
  time: string | null;
  language: string | null;
  language_label: string | null;
  status: "abierta" | "cerrada" | "en_curso" | "completada" | "cancelada";
  status_label: string;
  seats_taken: number;
  capacity: number | null;
  min_pax: number;
  reservations: number;
  resource_status: "pendiente" | "asignada" | "confirmada";
  over_capacity: boolean;
  below_min: boolean;
  meeting_point: string | null;
  guide: { id: string; name: string } | null;
  driver: { id: string; name: string } | null;
  vehicle: { id: string; name: string; capacity: number } | null;
  shared_cost?: string;
  cost_currency?: "PEN" | "USD";
}

export interface SharedDepartureList {
  items: SharedDepartureRow[];
  today: string;
  kpis: { today: number; without_resources: number; over_capacity: number; below_min: number; passengers: number };
  can: { assign: boolean; costs: boolean };
}

export interface SharedDepartureMember {
  assignment_id: string;
  lock_version: number;
  status: string;
  label: string;
  time: string | null;
  order_code: string;
  reservation_id: string;
  reservation: { code: string; client: string };
  service_code: string;
  pax: number;
  pickup?: Pickup;
  cost_share?: string;
}

export interface SharedDeparturePassenger {
  id: string;
  name: string;
  type: string;
  nationality: string | null;
  diet: string | null;
  lead: boolean;
  phone: string | null;
  reservation: string;
  checked_at: string | null;
}

export interface SharedDepartureTarget {
  code: string;
  time: string | null;
  language: string | null;
  seats_taken: number;
  capacity: number | null;
}

export interface SharedDepartureDetail extends SharedDepartureRow {
  notes: string | null;
  warnings_ack: { items?: string[]; user?: string; at?: string } | null;
  members: SharedDepartureMember[];
  roster: SharedDeparturePassenger[];
  targets: SharedDepartureTarget[];
  options: ResourceOptions | null;
  languages: SelectOption[];
}

export interface SharedDeparturePreview {
  blocks: string[];
  warnings: string[];
  ready: boolean;
  offers: { split: boolean; vehicles: (SelectOption & { capacity: number })[] };
  context: { passengers: number; reservations: number; languages: string[]; recipients: number };
}

export const SHARED_LIVE = ["abierta", "cerrada"];

export const SHARED_MOVABLE = ["pendiente", "asignada", "confirmada"];

export const sharedHref = (code: string) => `/operaciones/salidas-compartidas/${encodeURIComponent(code)}`;

export const seatsLabel = (row: Pick<SharedDepartureRow, "seats_taken" | "capacity">) => (row.capacity === null ? `${row.seats_taken} pasajeros` : `${row.seats_taken} de ${row.capacity} plazas`);
