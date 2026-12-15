export type ReconciliationStatus = "pendiente" | "conciliada" | "diferencia" | "sin_proveedor";

export interface ThirdPartyBookingRow {
  id: string;
  provider: string;
  kind: string;
  summary: string;
  pnr: string | null;
  status: string;
  reservation_code: string | null;
  service_code: string | null;
  cost_amount: string | null;
  cost_currency: string | null;
  sell_amount: string;
  sell_currency: string;
  markup_pct: string | null;
  fx_rate: string | null;
  payable: { code: string; amount: string; currency: string; status: string } | null;
  penalty_amount: string | null;
  penalty_payable_code: string | null;
  cancelled_at: string | null;
  reconciliation_status: ReconciliationStatus | null;
  reconciliation_label: string | null;
  reconciliation_note: string | null;
  provider_confirmed_net: string | null;
  reconciled_at: string | null;
  can_accept: boolean;
}

export interface ThirdPartyBookingsOverview {
  rows: ThirdPartyBookingRow[];
  kpis: { key: ReconciliationStatus; label: string; count: number }[];
  provider_linked: boolean;
  available: boolean;
}

export const RECONCILIATION_TONES: Record<ReconciliationStatus, "ok" | "warn" | "bad" | "mute"> = {
  pendiente: "mute",
  conciliada: "ok",
  diferencia: "bad",
  sin_proveedor: "warn",
};

export function reconciliationSummary(summary: { checked: number; conciliada: number; diferencia: number; sin_proveedor: number; errores: number }): string {
  if (summary.checked === 0) return "No hay reservas con proveedores externos por conciliar.";
  const parts = [`${summary.conciliada} conciliadas`];
  if (summary.diferencia > 0) parts.push(`${summary.diferencia} con diferencia`);
  if (summary.sin_proveedor > 0) parts.push(`${summary.sin_proveedor} sin proveedor vinculado`);
  if (summary.errores > 0) parts.push(`${summary.errores} sin respuesta del proveedor`);
  return `Revisamos ${summary.checked} ${summary.checked === 1 ? "reserva" : "reservas"}: ${parts.join(", ")}.`;
}
