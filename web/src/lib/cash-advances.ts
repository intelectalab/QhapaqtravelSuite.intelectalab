export interface CashAdvanceExpense {
  id: string;
  category: string;
  description: string | null;
  amount: number;
  spent_on: string;
  receipt_type: string | null;
  receipt_label: string | null;
  series_number: string | null;
  supplier_name: string | null;
  evidence: { id: string; name: string; mime: string } | null;
  source: "web" | "app";
  captured_at: string | null;
  offline: boolean;
  location: { lat: number; lng: number } | null;
  by: string | null;
}

export interface CashAdvanceRow {
  id: string;
  code: string;
  guide_id: string;
  guide: string;
  date: string;
  currency: "PEN" | "USD";
  amount: number;
  expected_amount: number | null;
  spent: number;
  balance: number;
  returned: number;
  reimbursed: number;
  purpose: string;
  status: "entregado" | "rendido_parcial" | "rendido" | "saldo_devuelto" | "anulado";
  status_label: string;
  open: boolean;
  account: { code: string; name: string };
  target: { kind: "orden" | "salida"; code: string; label: string; reservation: string | null };
  expenses_count: number;
  delivered_by: string | null;
  delivered_at: string;
  settled_at: string | null;
  lock_version: number;
}

export interface CashAdvanceCan {
  deliver: boolean;
  expenses: boolean;
}

export interface CashAdvanceList {
  items: CashAdvanceRow[];
  metrics: { open: number; pending_pen: number; overdue: number; settled_month: number };
  pending_by_guide: { guide_id: string; guide: string; currency: string; advances: number; delivered: number; spent: number; pending: number; oldest: string }[];
  can: CashAdvanceCan;
}

export interface CashAdvanceDetail extends CashAdvanceRow {
  note: string | null;
  warnings_ack: { warnings: string[]; at: string } | null;
  void_reason: string | null;
  expenses: CashAdvanceExpense[];
  movements: { code: string; type: string; type_label: string; direction: "in" | "out"; amount: number; currency: string; date: string; account: string; voided: boolean }[];
  can: CashAdvanceCan;
}

export interface CashAdvanceOptions {
  categories: string[];
  statuses: { value: string; label: string }[];
  receipts: { value: string; label: string }[];
  guides: { value: string; label: string; status: string }[];
  accounts: { value: string; label: string; currency: "PEN" | "USD"; kind: string }[];
  orders: { value: string; label: string; date: string; guides: string[] }[];
  departures: { value: string; label: string; date: string; guides: string[] }[];
  cap_pct: number;
}

export const ADVANCE_TONE: Record<CashAdvanceRow["status"], "warn" | "info" | "ok" | "mute"> = { entregado: "warn", rendido_parcial: "info", rendido: "ok", saldo_devuelto: "ok", anulado: "mute" };
