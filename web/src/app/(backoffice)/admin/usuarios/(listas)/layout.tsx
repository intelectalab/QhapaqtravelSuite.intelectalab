import type { ReactNode } from "react";
import { NoAccess } from "@/components/shell/NoAccess";
import { PageHeader } from "@/components/shell/PageHeader";
import { InfoTip } from "@/components/ui/InfoTip";
import { TabbedCard } from "@/components/ui/RouteTabs";
import { UserInviteAction } from "@/features/users/UserForms";
import { plural } from "@/lib/format";
import { listAccessRequests, listSedes, listTeam } from "@/lib/server/users";

export default async function UsersLayout({ children }: { children: ReactNode }) {
  const [team, sedes, requests] = await Promise.all([listTeam(), listSedes(), listAccessRequests()]);
  if (!team) return <NoAccess home="/dashboard" />;
  const internal = team.users.filter((user) => user.status === "activo" && !user.channel).length;
  const channel = team.users.filter((user) => user.status === "activo" && user.channel).length;
  const activeSedes = sedes?.sedes.filter((sede) => sede.status === "activa").length ?? null;
  const sedeText = activeSedes === null || !sedes ? null : sedes.limit === null ? plural(activeSedes, "sede activa", "sedes activas") : `${activeSedes} de ${sedes.limit} sedes del plan`;

  return (
    <>
      <PageHeader
        title="Usuarios"
        subtitle={[plural(internal, "activo interno", "activos internos"), channel > 0 ? `${channel} de canal` : null, sedeText].filter(Boolean).join(" · ")}
        info={<InfoTip>Las personas invitadas reciben un correo para crear su contraseña. El enlace vence a las 72 horas. Los roles con datos sensibles exigen verificación en dos pasos. Los usuarios internos son el equipo de la agencia y cuentan para el límite del plan; los de canal son clientes, agencias aliadas, proveedores y pasajeros con acceso a su portal.</InfoTip>}
        actions={<UserInviteAction options={team.options} />}
      />
      <TabbedCard
        tabs={[
          { href: "/admin/usuarios", label: "Personas" },
          { href: "/admin/usuarios/solicitudes", label: "Solicitudes de acceso", count: requests?.filter((item) => item.status === "pendiente").length },
        ]}
      >
        {children}
      </TabbedCard>
    </>
  );
}
