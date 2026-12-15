import { afterEach, describe, expect, it, vi } from "vitest";
import { realtimeOrigin } from "./realtime-origin";
import { contentSecurityPolicy } from "./security-headers";

const reverb = (host: string, port: string | undefined, scheme: string) => {
  vi.stubEnv("NEXT_PUBLIC_REVERB_APP_KEY", "clave");
  vi.stubEnv("NEXT_PUBLIC_REVERB_HOST", host);
  vi.stubEnv("NEXT_PUBLIC_REVERB_SCHEME", scheme);
  if (port === undefined) vi.stubEnv("NEXT_PUBLIC_REVERB_PORT", undefined as unknown as string);
  else vi.stubEnv("NEXT_PUBLIC_REVERB_PORT", port);
};

afterEach(() => vi.unstubAllEnvs());

describe("origen del tiempo real en la CSP", () => {
  it("permite en connect-src el mismo servidor al que se conecta el socket", () => {
    reverb("localhost", "8080", "http");

    expect(realtimeOrigin()).toBe("ws://localhost:8080");
    expect(contentSecurityPolicy("n0nce")).toContain("connect-src 'self' ws://localhost:8080;");
  });

  it("usa wss y el puerto 443 cuando el servidor es seguro", () => {
    reverb("ws.kipucontrol.pe", undefined, "https");

    expect(realtimeOrigin()).toBe("wss://ws.kipucontrol.pe:443");
  });

  it("no agrega nada si falta la clave o el host trae caracteres no válidos", () => {
    reverb("localhost", "8080", "http");
    vi.stubEnv("NEXT_PUBLIC_REVERB_APP_KEY", "");
    expect(realtimeOrigin()).toBeNull();
    expect(contentSecurityPolicy("n0nce")).toContain("connect-src 'self';");

    reverb("evil.com; script-src *", "8080", "http");
    expect(realtimeOrigin()).toBeNull();
  });
});
