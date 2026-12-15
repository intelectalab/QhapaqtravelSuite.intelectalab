import { NextRequest } from "next/server";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { clearHostCache, SITE_AGENCY_HEADER } from "@/lib/site-host";

async function run(host: string, path: string) {
  const { proxy } = await import("@/proxy");
  return proxy(new NextRequest(new URL(`https://${host}${path}`), { headers: { host } }));
}

beforeEach(() => {
  vi.stubEnv("NEXT_PUBLIC_APP_DOMAIN", "kipucontrol.com");
  vi.stubEnv("SITE_HOST_ROUTING", "");
  vi.stubEnv("SHOWCASE_DOMAIN", "");
  clearHostCache();
  vi.stubGlobal(
    "fetch",
    vi.fn(async (input: string) => {
      const url = new URL(input);
      if (url.pathname.endsWith("/public/site-host")) {
        const known = url.searchParams.get("host") === "www.andeshorizonte.com";
        return new Response(JSON.stringify(known ? { data: { subdomain: "andeshorizonte", purpose: "principal" } } : {}), { status: known ? 200 : 404, headers: { "Content-Type": "application/json" } });
      }
      return new Response(JSON.stringify({ data: { csp_domains: [] } }), { status: 200, headers: { "Content-Type": "application/json" } });
    }),
  );
});

afterEach(() => {
  vi.unstubAllEnvs();
  vi.unstubAllGlobals();
});

describe("proxy por host", () => {
  it("andeshorizonte.kipucontrol.com/ muestra el sitio de esa agencia en la raíz", async () => {
    const response = await run("andeshorizonte.kipucontrol.com", "/");
    expect(response.headers.get("x-middleware-rewrite")).toBe("https://andeshorizonte.kipucontrol.com/sitio/andeshorizonte");
    expect(response.headers.get(`x-middleware-request-${SITE_AGENCY_HEADER}`)).toBe("andeshorizonte");
    expect(response.headers.get("Content-Security-Policy")).toBeTruthy();
  });

  it("kipucontrol.com/ sigue mostrando la landing y www no se toma como agencia", async () => {
    for (const host of ["kipucontrol.com", "www.kipucontrol.com"]) {
      const response = await run(host, "/");
      expect(response.headers.get("x-middleware-rewrite")).toBeNull();
      expect(response.headers.get("x-middleware-next")).toBe("1");
      expect(response.headers.get(`x-middleware-request-${SITE_AGENCY_HEADER}`)).toBeNull();
    }
  });

  it("el dominio propio verificado muestra el mismo sitio y /sitio/ sigue funcionando en la plataforma", async () => {
    const own = await run("www.andeshorizonte.com", "/tours");
    expect(own.headers.get("x-middleware-rewrite")).toBe("https://www.andeshorizonte.com/sitio/andeshorizonte/tours");
    const legacy = await run("kipucontrol.com", "/sitio/andeshorizonte/tours");
    expect(legacy.headers.get("x-middleware-rewrite")).toBeNull();
    expect(legacy.headers.get("x-middleware-next")).toBe("1");
  });

  it("un host desconocido muestra la página de dominio sin configurar, no la landing ni un error del servidor", async () => {
    const response = await run("mal-apuntado.example.org", "/");
    expect(response.status).toBe(404);
    expect(response.headers.get("x-middleware-rewrite")).toBe("https://mal-apuntado.example.org/dominio-sin-configurar");
  });

  it("el prefijo /sitio/ en el subdominio redirige a la raíz y el ingreso va al dominio de la plataforma", async () => {
    const strip = await run("andeshorizonte.kipucontrol.com", "/sitio/andeshorizonte/blog");
    expect(strip.status).toBe(307);
    expect(strip.headers.get("location")).toBe("https://andeshorizonte.kipucontrol.com/blog");
    const login = await run("andeshorizonte.kipucontrol.com", "/login");
    expect(login.headers.get("location")).toBe("https://kipucontrol.com/login");
  });
});
