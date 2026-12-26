import type { Metadata } from "next";
import { SupplierRoomingView } from "@/features/supplier-portal/SupplierRoomingView";
import type { SupplierRooming } from "@/lib/supplier-portal";
import { supplierData } from "../data";

export const metadata: Metadata = { title: "Listas de habitaciones" };

export default async function SupplierRoomingPage() {
  const data = await supplierData<SupplierRooming>("/rooming-lists", "No pudimos cargar tus listas de habitaciones.");
  return <SupplierRoomingView data={data} />;
}
