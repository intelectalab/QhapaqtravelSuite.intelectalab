import type { Metadata } from "next";
import { TrashTable } from "@/features/admin/Trash";
import type { TrashItem } from "@/lib/backups";
import { getCollection } from "@/lib/server/resource";

export const metadata: Metadata = { title: "Papelera" };

export default async function TrashPage() {
  const trash = await getCollection<TrashItem, unknown>("/admin/trash", "No pudimos cargar la papelera.");
  if (!trash) return null;
  return <TrashTable rows={trash.items} />;
}
