import type { Metadata } from "next";
import { UsersTable } from "@/features/users/UsersTable";
import { currentUser } from "@/lib/server/me";
import { listTeam } from "@/lib/server/users";

export const metadata: Metadata = { title: "Usuarios" };

export default async function UsuariosPage({ searchParams }: PageProps<"/admin/usuarios">) {
  const { q } = await searchParams;
  const [team, me] = await Promise.all([listTeam(), currentUser()]);
  if (!team) return null;
  return <UsersTable users={team.users} options={team.options} viewerId={me.id} initialSearch={typeof q === "string" ? q : undefined} />;
}
