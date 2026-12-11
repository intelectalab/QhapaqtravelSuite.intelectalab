export interface GoogleSignupSummary {
  enabled: boolean;
  client_id: string;
  secret_set: boolean;
  secret_hint: string | null;
  status: "activa" | "incompleta" | "apagada";
  redirect_uri: string;
  javascript_origin: string;
  last_signup_at: string | null;
  updated_at: string | null;
}

export interface GoogleProfile {
  email: string;
  name: string;
}

export const GOOGLE_TICKET = /^[A-Za-z0-9]{48}$/;
