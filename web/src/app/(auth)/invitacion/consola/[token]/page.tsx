import { CircleAlert } from "lucide-react";
import { productText } from "@/lib/server/brand";
import type { Metadata } from "next";
import Link from "next/link";
import { InvitationForm } from "@/features/auth/InvitationForm";
import { apiFetch } from "@/lib/server/api";
import { acceptConsoleInvitation } from "../../actions";

export const metadata: Metadata = { title: "Activa tu acceso a la consola" };

interface ConsoleInvitation {
  name: string;
  email: string;
  role_label: string;
  require_mfa?: boolean;
}

export default async function ConsoleInvitationPage({ params }: PageProps<"/invitacion/consola/[token]">) {
  const { token } = await params;
  const result = await apiFetch<ConsoleInvitation>(`/platform/auth/invitations/${encodeURIComponent(token)}`, { auth: false });

  if (!result.ok || !result.data) {
    return (
      <div className="flex flex-col gap-4">
        <span className="grid h-12 w-12 place-items-center rounded-2xl bg-bad/10 text-bad">
          <CircleAlert size={24} />
        </span>
        <h2 className="text-[28px] font-bold tracking-[-0.035em]">No pudimos abrir la invitación</h2>
        <p className="text-fg-3">{result.error?.message ?? "El enlace no es válido."}</p>
        <Link href="/login" className="text-[14px] font-semibold text-accent hover:underline">
          Ir a iniciar sesión
        </Link>
      </div>
    );
  }

  return <InvitationForm action={acceptConsoleInvitation} token={token} name={result.data.name} email={result.data.email} agency={await productText("la consola de {producto}")} role={result.data.role_label} requireMfa={result.data.require_mfa ?? true} />;
}
