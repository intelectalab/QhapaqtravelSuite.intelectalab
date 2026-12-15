import type { Labels, Option } from "@/lib/growth";

export type OtaDifferenceReason = "no_encontrada" | "monto_distinto" | "comision_distinta" | "no_liquidada" | "cancelada" | "duplicada" | "moneda_distinta";

export interface OtaSettlement {
  code: string;
  connection: { code: string; name: string; ota: string; ota_label: string };
  source: "archivo" | "api";
  payout_ref: string | null;
  payout_date: string | null;
  period_from: string;
  period_to: string;
  currency: string;
  declared_total: string | null;
  lines_total: string;
  total_gap: string | null;
  lines_count: number;
  matched_count: number;
  open_count: number;
  status: "abierta" | "conciliada";
  status_label: string;
  filename: string | null;
  created_at: string;
  open_by_reason?: Partial<Record<OtaDifferenceReason, number>>;
}

export interface OtaSettlementLine {
  id: string;
  settlement: string;
  connection: { code: string; name: string; ota_label: string };
  line_no: number;
  kind: "linea" | "faltante";
  ota_booking_ref: string;
  reservation: string | null;
  travel_date: string | null;
  currency: string;
  gross_amount: string | null;
  commission_amount: string | null;
  net_amount: string | null;
  expected_gross: string | null;
  expected_commission: string | null;
  expected_net: string | null;
  difference_amount: string | null;
  status: "conciliada" | "diferencia" | "resuelta";
  status_label: string;
  reason: OtaDifferenceReason | null;
  reason_label: string | null;
  resolution: string | null;
  resolution_label: string | null;
  resolution_note: string | null;
  resolved_by: string | null;
  resolved_at: string | null;
  settled_in: string | null;
}

export interface OtaSettlementOverview {
  kpis: { open: number; open_amount: string | null; settlements: number; matched_pct: string | null };
  reasons: { value: OtaDifferenceReason; label: string; count: number; amount: string | null }[];
  connections: (Option & { tolerance: string; hint?: string })[];
  catalogs: { reasons: Labels; statuses: Labels; line_statuses: Labels; resolutions: Labels };
}

export const REASON_GROUPS: { id: string; label: string; reasons: OtaDifferenceReason[]; info: string }[] = [
  { id: "montos", label: "Montos distintos", reasons: ["monto_distinto", "comision_distinta", "moneda_distinta"], info: "La OTA pagó otro neto, cobró otra comisión o pagó en otra moneda que la reserva." },
  { id: "no_pagadas", label: "Reservas sin pagar", reasons: ["no_liquidada"], info: "Reservas confirmadas del periodo que la OTA no incluyó. Si llegan en otra liquidación, se cierran solas." },
  { id: "sin_reserva", label: "Pagos sin reserva", reasons: ["no_encontrada"], info: "Líneas que la OTA pagó y que no corresponden a ninguna reserva de esta conexión." },
  { id: "otras", label: "Canceladas o repetidas", reasons: ["cancelada", "duplicada"], info: "La OTA pagó una reserva cancelada o la volvió a pagar después de liquidarla." },
];

export interface OtaPlatformChannel {
  ota: "viator" | "getyourguide" | "civitatis";
  label: string;
  protocol: string;
  credentials: "agencia" | "plataforma" | "emitida";
  enabled: boolean;
  mode: "sandbox" | "produccion";
  state: "sin_configurar" | "incompleta" | "activa";
  state_label: string;
  fields: { field: string; label: string; set: boolean; hint: string | null }[];
  endpoint: string;
  activation: string;
  last_test: { ok: boolean; message: string; at: string } | null;
}

export interface OtaPlatformSummary {
  otas: OtaPlatformChannel[];
  modes: Labels;
  secret_fields: Record<string, Labels>;
}
