import type { LegalKey, LegalText } from "@/features/software/content/legal";
import type { SiteContent } from "@/features/software/content/site-content";
import type { AuditEntry } from "./admin";

export const LANDING_BASE = "/plataforma/personalizacion";

export const LEGAL_ADMIN = `${LANDING_BASE}/legales`;

export const landingPageHref = (page: string) => `${LANDING_BASE}/web/${page}`;

export interface PhotoUsage {
  page: string;
  section: string;
  label: string;
}

export interface LandingSiteOverview {
  content: SiteContent;
  usages: Record<string, PhotoUsage[]>;
  lock_version: number;
  updated_at: string | null;
  history: AuditEntry[];
  can_manage: boolean;
}

export interface LandingEditState {
  message: string | null;
  done: boolean;
  errors: Record<string, string>;
}

export const LANDING_EDIT_INITIAL: LandingEditState = { message: null, done: false, errors: {} };

export interface LandingUploadResult {
  key?: string;
  error?: string;
}

export const LANDING_PHOTO_ACCEPT = "image/jpeg,image/png,image/webp";

export const LANDING_PHOTO_MB = 5;

export const LANDING_ALT_MAX = 200;

export interface LegalVersionRow {
  version: string;
  provisional: boolean;
  effective_on: string;
  note: string | null;
  status: "publicado" | "retirado";
  kind: "cambio" | "correccion" | null;
  published_at: string | null;
  published_by: string | null;
  withdrawn_reason: string | null;
  notified_at: string | null;
  notified_tenants: number;
  accepted: number;
}

export interface LegalDraft extends Pick<LegalText, "title" | "summary" | "sections" | "provisional"> {
  updated_at: string;
  lock_version: number;
}

export interface LegalDocumentAdmin {
  key: LegalKey;
  label: string;
  current: LegalText;
  upcoming: (LegalText & { note: string }) | null;
  draft: LegalDraft | null;
  suggested_version: string;
  versions: LegalVersionRow[];
}

export interface LegalOverview {
  documents: LegalDocumentAdmin[];
  notice_days: number;
  today: string;
  recipients: number;
  history: AuditEntry[];
  can_manage: boolean;
}
