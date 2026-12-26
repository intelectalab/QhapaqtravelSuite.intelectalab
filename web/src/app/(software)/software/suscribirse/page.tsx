import { CloudOff } from "lucide-react";
import type { Metadata } from "next";
import { landingAlternates } from "@/lib/landing-seo";
import { softwareOrigin } from "@/lib/server/landing-content";
import { EmptyState } from "@/components/ui/EmptyState";
import { getLegalStatus } from "@/features/software/content/legal-server";
import { getLandingSite } from "@/features/software/content/server";
import { TitleLines } from "@/features/software/content/TitleLines";
import { getDemoOptions, getLandingCatalog } from "@/features/software/data";
import { Eyebrow } from "@/features/software/Section";
import { SignupWizard, type SignupGoogle } from "@/features/software/SignupWizard";
import { GOOGLE_TICKET, type GoogleProfile } from "@/lib/google-signup";
import type { SignupCycle } from "@/lib/landing";
import { apiFetch } from "@/lib/server/api";

export async function generateMetadata(): Promise<Metadata> {
  const seo = (await getLandingSite()).section("suscripcion", "buscadores");
  return {
    title: seo.text("titulo"),
    description: seo.text("descripcion"),
    alternates: landingAlternates(`${await softwareOrigin()}/software/suscribirse`),
  };
}

const CYCLES: SignupCycle[] = ["mensual", "anual", "prueba"];

async function googleState(param: string | undefined): Promise<SignupGoogle> {
  const [availability, profile] = await Promise.all([
    apiFetch<{ available: boolean }>("/public/landing/google", { auth: false }),
    param && GOOGLE_TICKET.test(param) ? apiFetch<GoogleProfile>(`/public/landing/google/tickets/${param}`, { auth: false }) : Promise.resolve(null),
  ]);
  const ticket = profile?.ok && profile.data ? { ticket: param as string, ...profile.data } : null;
  const notice = param === "error" || (param && GOOGLE_TICKET.test(param) && !ticket) ? "Google no confirmó tu cuenta. Vuelve a intentarlo o completa el formulario." : null;
  return { available: availability.ok && availability.data?.available === true, profile: ticket, notice };
}

export default async function SuscribirsePage({ searchParams }: { searchParams: Promise<Record<string, string | undefined>> }) {
  const [params, catalog, options, site, legal] = await Promise.all([searchParams, getLandingCatalog(), getDemoOptions(), getLandingSite(), getLegalStatus()]);
  const hero = site.section("suscripcion", "portada");
  const google = await googleState(params.google);
  const cycle = CYCLES.includes(params.ciclo as SignupCycle) ? (params.ciclo as SignupCycle) : "prueba";
  const attribution = Object.fromEntries(Object.entries({ utm_source: params.utm_source, utm_medium: params.utm_medium, utm_campaign: params.utm_campaign, gclid: params.gclid, fbclid: params.fbclid }).filter((entry): entry is [string, string] => typeof entry[1] === "string" && entry[1] !== ""));

  return (
    <section>
      <div className="mx-auto max-w-[1152px] px-5 py-9 sm:px-8 sm:py-11">
        <Eyebrow>{hero.text("etiqueta")}</Eyebrow>
        <h1 className="mt-3 text-[31px] leading-[1.17] text-title sm:text-[38px]">
          <TitleLines lines={hero.lines("titulo")} />
        </h1>
        <p className="mb-9 mt-3 max-w-[62ch] text-[17px] leading-[1.6] text-fg-2">{hero.text("texto")}</p>
        {catalog && options ? (
          <SignupWizard catalog={catalog} businessTypes={options.business_types} leadOptions={options} initialPlan={params.plan} initialCycle={cycle} attribution={attribution} google={google} legal={{ terms: legal.terminos.version, privacy: legal.privacidad.version }} />
        ) : (
          <EmptyState icon={<CloudOff size={22} />} title="La suscripción no está disponible" description="Vuelve a intentarlo en unos segundos." />
        )}
      </div>
    </section>
  );
}
