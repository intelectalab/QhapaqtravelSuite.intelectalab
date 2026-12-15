import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { classifyHost, clearHostCache, hostRouting, isReservedSubdomain, platformOrigin, resolveCustomHost, routeForHost, siteRoute } from "@/lib/site-host";

function siteHostFetch(table: Record<string, { subdomain: string; purpose: string } | null>) {
  const calls: string[] = [];
  vi.stubGlobal(
    "fetch",
    vi.fn(async (input: string) => {
      const url = new URL(input);
      calls.push(url.pathname + url.search);
      if (url.pathname.endsWith("/public/site-host")) {
        const site = table[url.searchParams.get("host") ?? ""];
        return new Response(JSON.stringify(site ? { data: { host: url.searchParams.get("host"), ...site, kind: "propio" } } : { code: "NOT_FOUND" }), { status: site ? 200 : 404, headers: { "Content-Type": "application/json" } });
      }
      return new Response(JSON.stringify({ data: {} }), { status: 200, headers: { "Content-Type": "application/json" } });
    }),
  );
  return calls;
}

beforeEach(() => {
  vi.stubEnv("NEXT_PUBLIC_APP_DOMAIN", "kipucontrol.com");
  vi.stubEnv("SITE_HOST_ROUTING", "");
  vi.stubEnv("SITES_RESERVED_SUBDOMAINS", "");
  vi.stubEnv("PLATFORM_EXTRA_HOSTS", "");
  clearHostCache();
});

afterEach(() => {
  vi.unstubAllEnvs();
  vi.unstubAllGlobals();
});

describe("clasificación del host", () => {
  it("el dominio de la plataforma, www y los reservados no son agencias", () => {
    for (const host of ["kipucontrol.com", "KIPUCONTROL.com:443", "www.kipucontrol.com", "api.kipucontrol.com", "sites.kipucontrol.com", "localhost:3200", "127.0.0.1:3000", "web:3000", "[::1]:3000", null]) {
      expect(classifyHost(host)).toEqual({ kind: "platform" });
    }
    expect(isReservedSubdomain("WWW")).toBe(true);
  });

  it("un subdominio de una sola etiqueta es la agencia y cualquier otro host es dominio propio", () => {
    expect(classifyHost("andeshorizonte.kipucontrol.com")).toEqual({ kind: "agency", subdomain: "andeshorizonte" });
    expect(classifyHost("Andes.KipuControl.com:443, proxy.interno")).toEqual({ kind: "agency", subdomain: "andes" });
    expect(classifyHost("www.andeshorizonte.com")).toEqual({ kind: "custom", host: "www.andeshorizonte.com" });
    expect(classifyHost("a.b.kipucontrol.com")).toEqual({ kind: "unknown", host: "a.b.kipucontrol.com" });
  });

  it("los reservados y los hosts extra son configurables", () => {
    vi.stubEnv("SITES_RESERVED_SUBDOMAINS", "panel");
    vi.stubEnv("PLATFORM_EXTRA_HOSTS", "kipucontrol.intelectalab.com");
    expect(classifyHost("panel.kipucontrol.com")).toEqual({ kind: "platform" });
    expect(classifyHost("www.kipucontrol.com")).toEqual({ kind: "agency", subdomain: "www" });
    expect(classifyHost("kipucontrol.intelectalab.com")).toEqual({ kind: "platform" });
  });

  it("en desarrollo con localhost solo se resuelven subdominios, salvo que se pida otra cosa", () => {
    vi.stubEnv("NEXT_PUBLIC_APP_DOMAIN", "localhost");
    expect(hostRouting()).toBe("subdomain");
    vi.stubEnv("SITE_HOST_ROUTING", "off");
    expect(hostRouting()).toBe("off");
  });
});

describe("ruta del sitio en la raíz", () => {
  it("reescribe a /sitio/<agencia> y quita el prefijo si alguien lo escribe", () => {
    expect(siteRoute("andes", "/")).toEqual({ kind: "rewrite", path: "/sitio/andes", agency: "andes" });
    expect(siteRoute("andes", "/tours/inca-trail")).toEqual({ kind: "rewrite", path: "/sitio/andes/tours/inca-trail", agency: "andes" });
    expect(siteRoute("andes", "/sitio/andes/blog")).toEqual({ kind: "redirect", path: "/blog" });
    expect(siteRoute("andes", "/sitio/andes")).toEqual({ kind: "redirect", path: "/" });
    expect(siteRoute("andes", "/_next/static/chunk.js")).toBeNull();
    expect(siteRoute("andes", "/widget/abc")).toBeNull();
    expect(siteRoute("andes", "/login")).toEqual({ kind: "platform", path: "/login" });
  });

  it("el uso del dominio propio decide la portada", () => {
    expect(siteRoute("andes", "/", "blog")).toEqual({ kind: "rewrite", path: "/sitio/andes/blog", agency: "andes" });
    expect(siteRoute("andes", "/", "reservas")).toEqual({ kind: "rewrite", path: "/sitio/andes/tours", agency: "andes" });
    expect(siteRoute("andes", "/contacto", "blog")).toEqual({ kind: "rewrite", path: "/sitio/andes/contacto", agency: "andes" });
    expect(siteRoute("andes", "/", "portal")).toEqual({ kind: "redirect", path: "/portal" });
    expect(siteRoute("andes", "/portal/viajes", "portal")).toBeNull();
  });

  it("el origen de la plataforma conserva el puerto y el protocolo", () => {
    expect(platformOrigin("andes.kipucontrol.com", "https:")).toBe("https://kipucontrol.com");
    vi.stubEnv("NEXT_PUBLIC_APP_DOMAIN", "localhost");
    expect(platformOrigin("andes.localhost:3200", "http:")).toBe("http://localhost:3200");
  });
});

describe("dominio propio consultado al backend", () => {
  it("pregunta una vez y guarda la respuesta en caché, también la negativa", async () => {
    const calls = siteHostFetch({ "www.andeshorizonte.com": { subdomain: "andes", purpose: "principal" } });
    await expect(resolveCustomHost("www.andeshorizonte.com", 1000)).resolves.toEqual({ subdomain: "andes", purpose: "principal" });
    await expect(resolveCustomHost("www.andeshorizonte.com", 30_000)).resolves.toEqual({ subdomain: "andes", purpose: "principal" });
    await expect(resolveCustomHost("nadie.example.org", 1000)).resolves.toBeNull();
    await expect(resolveCustomHost("nadie.example.org", 20_000)).resolves.toBeNull();
    expect(calls).toEqual(["/api/v1/public/site-host?host=www.andeshorizonte.com", "/api/v1/public/site-host?host=nadie.example.org"]);
    await resolveCustomHost("www.andeshorizonte.com", 70_000);
    expect(calls).toHaveLength(3);
  });

  it("si el backend no responde no deja la caída en caché", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => new Response("caído", { status: 503 })));
    await expect(resolveCustomHost("www.andeshorizonte.com")).resolves.toBeNull();
    const calls = siteHostFetch({ "www.andeshorizonte.com": { subdomain: "andes", purpose: "principal" } });
    await expect(resolveCustomHost("www.andeshorizonte.com")).resolves.toEqual({ subdomain: "andes", purpose: "principal" });
    expect(calls).toHaveLength(1);
  });

  it("decide la ruta completa por host", async () => {
    siteHostFetch({ "www.andeshorizonte.com": { subdomain: "andes", purpose: "principal" } });
    await expect(routeForHost("kipucontrol.com", "/")).resolves.toBeNull();
    await expect(routeForHost("www.kipucontrol.com", "/")).resolves.toBeNull();
    await expect(routeForHost("andes.kipucontrol.com", "/")).resolves.toEqual({ kind: "rewrite", path: "/sitio/andes", agency: "andes" });
    await expect(routeForHost("www.andeshorizonte.com", "/tours")).resolves.toEqual({ kind: "rewrite", path: "/sitio/andes/tours", agency: "andes" });
    await expect(routeForHost("mal-apuntado.example.org", "/")).resolves.toEqual({ kind: "unknown", host: "mal-apuntado.example.org" });
    await expect(routeForHost("mal-apuntado.example.org", "/_next/static/app.js")).resolves.toBeNull();
  });
});
