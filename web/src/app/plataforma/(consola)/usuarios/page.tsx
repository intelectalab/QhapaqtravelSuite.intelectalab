import type { Metadata } from "next";
import { ProductText } from "@/components/shell/BrandMark";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { ConsoleUserFormAction, ConsoleUsersTable } from "@/features/platform/ConsoleUsersTable";
import type { ConsoleUsersOverview } from "@/lib/platform";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Usuarios de la consola" };

export default async function UsuariosConsolaPage() {
  const overview = await platformGet<ConsoleUsersOverview>("/console-users");

  return (
    <>
      <PageHeader
        title="Usuarios de la consola"
        subtitle={<ProductText text="Quiénes entran a la consola de {producto} y qué pueden ver." />}
        info={<InfoTip>Cada persona recibe un correo para crear su contraseña y, en su primer ingreso, configura la verificación en dos pasos. Nadie puede cambiar su propio rol ni desactivarse a sí mismo, así siempre queda un Super Admin.</InfoTip>}
        actions={<ConsoleUserFormAction roles={overview.roles} />}
      />
      <ConsoleUsersTable overview={overview} />
    </>
  );
}
