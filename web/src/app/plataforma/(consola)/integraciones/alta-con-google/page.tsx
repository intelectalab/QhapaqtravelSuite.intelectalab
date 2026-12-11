import type { Metadata } from "next";
import { GoogleSignupCard } from "@/features/platform/GoogleSignupCard";
import type { GoogleSignupSummary } from "@/lib/google-signup";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Alta con Google" };

export default async function AltaConGooglePage() {
  return <GoogleSignupCard google={await platformGet<GoogleSignupSummary>("/integrations/google-signup")} />;
}
