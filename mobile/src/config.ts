import Constants from "expo-constants";

export const API_URL = (process.env.EXPO_PUBLIC_API_URL ?? "http://localhost:8000/api/v1").replace(/\/+$/, "");

export const APP_VERSION = Constants.expoConfig?.version ?? "1.0.0";

export const TENANT_HOST = process.env.EXPO_PUBLIC_TENANT_HOST ?? "";

const EXTRA = (Constants.expoConfig?.extra ?? {}) as { siteKey?: string };

export const SITE_KEY = EXTRA.siteKey ?? process.env.EXPO_PUBLIC_SITE_KEY ?? "";

export function siteHeaders(siteKey: string, tenantHost: string): Record<string, string> {
  if (siteKey.trim() !== "") return { "X-KipuControl-Key": siteKey.trim() };
  if (tenantHost.trim() !== "") return { "X-Forwarded-Host": tenantHost.trim() };
  return {};
}

export const ADVANCE_CATEGORIES = ["Entradas y boletos", "Alimentación del grupo", "Movilidad local", "Estacionamiento y peajes", "Combustible", "Propinas", "Botiquín y oxígeno", "Imprevistos", "Otros"] as const;

export const RECEIPT_TYPES = [
  { value: "sales_receipt", label: "Boleta" },
  { value: "invoice", label: "Factura" },
  { value: "ticket", label: "Ticket" },
  { value: "mobility_sheet", label: "Planilla de movilidad" },
  { value: "sworn_statement", label: "Declaración jurada" },
] as const;

export const INCIDENT_TYPES = ["Transporte", "Proveedor", "Salud del pasajero", "Horario", "Clima", "Documentación", "Equipaje", "Seguridad", "Capacidad", "Pasajero", "Otro"] as const;

export const SEVERITIES = [
  { value: "baja", label: "Baja" },
  { value: "media", label: "Media" },
  { value: "alta", label: "Alta" },
  { value: "critica", label: "Crítica" },
] as const;
