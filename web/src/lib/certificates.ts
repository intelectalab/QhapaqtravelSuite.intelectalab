export type CertificateDirectory = "letsencrypt" | "letsencrypt_staging" | "otro";
export type WildcardMode = "dns_api" | "manual";

export interface CertificateSettings {
  directory: CertificateDirectory;
  directory_url: string;
  email: string;
  alert_days: number;
  wildcard_mode: WildcardMode;
  wildcard_provider: string;
  wildcard_owner: string;
}

export interface CertificateAttention {
  id: string;
  host: string;
  tenant: string;
  ssl_status: string;
  ssl_expires_at: string | null;
  last_error: string | null;
  last_check_at: string | null;
}

export interface WildcardStatus {
  host: string;
  probe_host: string | null;
  checked_at: string | null;
  ok: boolean;
  expires_at: string | null;
  days_left: number | null;
  error: string | null;
  mode: WildcardMode;
  provider: string;
  owner: string;
}

export interface CertificatesOverview {
  driver: string;
  real: boolean;
  enforced: boolean;
  settings: CertificateSettings;
  directory_url: string;
  account_registered: boolean;
  tested_at: string | null;
  test_ok: boolean | null;
  test_message: string | null;
  paths: { challenge: string; certificates: string };
  platform_domain: string;
  cname_target: string;
  public_ip: string | null;
  reserved: string[];
  counts: { total: number; issued: number; waiting: number; failed: number };
  attention: CertificateAttention[];
  wildcard: WildcardStatus;
  lock_version: number;
}

export const DIRECTORY_LABELS: Record<CertificateDirectory, string> = {
  letsencrypt: "Let's Encrypt",
  letsencrypt_staging: "Let's Encrypt (pruebas)",
  otro: "Otro emisor ACME",
};

export const WILDCARD_LABELS: Record<WildcardMode, string> = {
  dns_api: "Automática por la API del DNS",
  manual: "Manual guiada",
};
