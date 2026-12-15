import { apiFile } from "@/lib/server/api";

const PASSTHROUGH = ["content-type", "content-length", "content-disposition"];

const MESSAGES: Record<number, string> = {
  401: "Tu sesión venció. Vuelve a ingresar para descargar el plugin.",
  403: "Tu rol no puede descargar el plugin de WordPress.",
  404: "El paquete del plugin no está disponible en este servidor.",
};

export async function GET() {
  const upstream = await apiFile("/channels/widget/wordpress/plugin");
  if (!upstream.ok || !upstream.body) {
    const status = upstream.status in MESSAGES ? upstream.status : 502;
    return Response.json({ message: MESSAGES[status] ?? "No pudimos descargar el plugin." }, { status, headers: { "Cache-Control": "no-store" } });
  }
  const headers = new Headers({ "Cache-Control": "private, no-store", "X-Content-Type-Options": "nosniff" });
  for (const name of PASSTHROUGH) {
    const value = upstream.headers.get(name);
    if (value) headers.set(name, value);
  }
  return new Response(upstream.body, { status: 200, headers });
}
