export interface TravelInventorySummary {
  provider: string;
  provider_label: string;
  environment: "pruebas" | "produccion";
  environment_label: string;
  offer_minutes: number;
  credentials: { field: string; label: string; set: boolean; hint: string | null }[];
  driver: string;
  driver_active: boolean;
  checked_at: string | null;
  check_status: "ok" | "error" | null;
  check_message: string | null;
  status: "lista" | "con_error" | "sin_clave" | "sin_probar";
  providers: { value: string; label: string }[];
  environments: { value: string; label: string }[];
  defaults: { provider: string; environment: string; offer_minutes: number };
}
