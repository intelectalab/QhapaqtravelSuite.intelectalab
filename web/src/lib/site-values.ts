import type { SiteLocale } from "./site-i18n";

const COUNTRIES = ["Perú", "Argentina", "Bolivia", "Brasil", "Chile", "Colombia", "Ecuador", "México", "Estados Unidos", "Canadá", "España", "Francia", "Alemania", "Reino Unido", "Italia", "Otro"];

const COUNTRIES_EN: Record<string, string> = {
  Perú: "Peru",
  Brasil: "Brazil",
  México: "Mexico",
  "Estados Unidos": "United States",
  Canadá: "Canada",
  España: "Spain",
  Francia: "France",
  Alemania: "Germany",
  "Reino Unido": "United Kingdom",
  Italia: "Italy",
  Otro: "Other",
};

const STATUS_EN: Record<string, string> = {
  pendiente: "Pending",
  confirmada: "Confirmed",
  confirmado: "Confirmed",
  en_curso: "In progress",
  finalizada: "Completed",
  completada: "Completed",
  cancelada: "Cancelled",
  cancelado: "Cancelled",
  reprogramada: "Rescheduled",
  solicitado: "Requested",
  pendiente_proveedor: "Awaiting supplier",
  pendiente_asignacion: "Being assigned",
  pendiente_pago: "Awaiting payment",
  pago_pendiente: "Awaiting payment",
  pago_rechazado: "Payment declined",
  expirado: "Expired",
  expirada: "Expired",
  abierta: "Open",
  parcial: "Partly paid",
  vencida: "Overdue",
  pagada: "Paid",
  pagado: "Paid",
  aplicado: "Applied",
  aplicada: "Applied",
  rechazado: "Declined",
  rechazada: "Declined",
  anulado: "Void",
  anulada: "Void",
  emitido: "Issued",
  enviado: "Sent",
  usado: "Used",
  recibida: "Received",
  en_proceso: "In progress",
  atendida: "Resolved",
  activo: "Active",
  activa: "Active",
};

export function siteCountries(locale: SiteLocale): { value: string; label: string }[] {
  return COUNTRIES.map((value) => ({ value, label: locale === "en" ? (COUNTRIES_EN[value] ?? value) : value }));
}

export function siteStatusLabel(locale: SiteLocale, status: string): string | undefined {
  return locale === "en" ? STATUS_EN[status] : undefined;
}
