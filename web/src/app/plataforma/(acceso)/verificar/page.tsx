import type { Metadata } from "next";
import { productText } from "@/lib/server/brand";
import { MfaForm, MfaSetupForm } from "@/features/auth/AuthForms";
import { REALMS } from "@/lib/realms";
import { platformConfirmMfaSetup, platformStartMfaSetup, platformVerifyMfa } from "../../actions";

export const metadata: Metadata = { title: "Verificación en dos pasos" };

export default async function PlatformMfaPage({ searchParams }: PageProps<"/plataforma/verificar">) {
  const { next, configurar } = await searchParams;
  const target = typeof next === "string" ? next : undefined;
  if (configurar === "1") return <MfaSetupForm begin={platformStartMfaSetup} finish={platformConfirmMfaSetup} next={target} switchHref={REALMS.platform.logout} reason={await productText("La consola de {producto} la exige.")} />;
  return <MfaForm action={platformVerifyMfa} switchHref={REALMS.platform.logout} next={target} />;
}
