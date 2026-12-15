import { apiFile } from "@/lib/server/api";
import { relayFile } from "@/lib/server/download";

export async function GET(request: Request) {
  const search = new URL(request.url).searchParams;
  const query = new URLSearchParams({ date: search.get("date") ?? "" });
  const hotel = search.get("hotel");
  if (hotel) query.set("hotel", hotel);
  return relayFile(await apiFile(`/ops/rooming-export?${query.toString()}`).catch(() => null), "No pudimos preparar el Excel del día.");
}
