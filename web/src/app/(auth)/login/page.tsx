import type { Metadata } from "next";
import Link from "next/link";
import { LoginForm } from "@/features/auth/AuthForms";
import { getLandingSite } from "@/features/software/content/server";
import { TRIAL_HREF } from "@/lib/software";
import { login } from "../actions";

export const metadata: Metadata = { title: "Iniciar sesión" };

export default async function LoginPage({ searchParams }: PageProps<"/login">) {
  const [{ next, activada, restablecida }, site] = await Promise.all([searchParams, getLandingSite()]);
  const content = site.section("ingreso", "formulario");
  const ready = typeof activada === "string" || typeof restablecida === "string";
  return (
    <LoginForm
      action={login}
      next={typeof next === "string" ? next : undefined}
      title={typeof restablecida === "string" ? "Contraseña actualizada" : ready ? "Tu cuenta está lista" : content.text("titulo")}
      description={ready ? "Entra con tu correo y la contraseña que acabas de crear." : content.text("texto")}
      recoverHref="/recuperar"
      footer={
        <div className="mt-4 grid gap-1 border-t border-line pt-5 text-[15px] text-fg-2">
          <p>
            {content.text("prueba_texto")}{" "}
            <Link href={TRIAL_HREF} className="font-semibold text-accent underline underline-offset-4">
              {content.text("prueba_enlace")}
            </Link>
          </p>
          <p>
            {content.text("ayuda_texto")}{" "}
            <Link href="/software/contacto" className="font-semibold text-accent underline underline-offset-4">
              {content.text("ayuda_enlace")}
            </Link>
          </p>
        </div>
      }
      email={typeof activada === "string" && activada.includes("@") ? activada : undefined}
    />
  );
}
