jest.mock("expo-sqlite", () => ({ openDatabaseAsync: jest.fn() }));
jest.mock("expo-crypto", () => ({ getRandomValues: (bytes: Uint8Array) => bytes, CryptoDigestAlgorithm: { SHA256: "SHA-256" }, digestStringAsync: jest.fn(async () => "ABC123") }));
jest.mock("expo-secure-store", () => ({ getItemAsync: jest.fn(), setItemAsync: jest.fn(), deleteItemAsync: jest.fn() }));
jest.mock("../src/api/session", () => ({ deviceId: jest.fn(async () => null) }));

import { manifestStatus, passHash, validateOffline, type LocalPass, type ManifestInfo } from "../src/data/offlineScan";

const NOW = Date.parse("2026-12-13T15:00:00Z");
const INFO: ManifestInfo = { enabled: true, generated_at: "2026-12-13T12:00:00Z", valid_until: "2026-12-14T04:59:59Z", passes: 3 };
const PASS: LocalPass = { hash: "h", assignment_id: "a-1", service_code: "RS-3483", service_name: "City tour Cusco", passenger_id: "p-1", name: "Ana Quispe", status: "emitido", scanned_at: null, waiver: "no_aplica", local: 0 };

describe("manifiesto de pases para escanear sin conexión (05 PROC-058)", () => {
  it("distingue sin descargar, apagado por la agencia, vencido y listo", () => {
    expect(manifestStatus(null, NOW)).toBe("missing");
    expect(manifestStatus({ ...INFO, enabled: false }, NOW)).toBe("disabled");
    expect(manifestStatus(INFO, Date.parse("2026-12-14T05:00:00Z"))).toBe("stale");
    expect(manifestStatus(INFO, NOW)).toBe("ready");
  });

  it("la huella del token es el SHA-256 en minúsculas, como token_hash del servidor", async () => {
    await expect(passHash("KPQtoken")).resolves.toBe("abc123");
  });
});

describe("validación local del pase", () => {
  it("registra el ingreso del pase vigente del servicio", () => {
    expect(validateOffline(PASS, "RS-3483", INFO, NOW)).toMatchObject({ tone: "ok", title: "Ingreso registrado", passengerId: "p-1" });
  });

  it("frena el pase desconocido, de otro servicio, anulado o ya usado", () => {
    expect(validateOffline(null, "RS-3483", INFO, NOW).title).toBe("Pase no reconocido");
    expect(validateOffline(PASS, "RS-3476", INFO, NOW)).toMatchObject({ tone: "bad", title: "No pertenece a este servicio" });
    expect(validateOffline({ ...PASS, status: "anulado" }, "RS-3483", INFO, NOW).title).toBe("Pase anulado");
    expect(validateOffline({ ...PASS, status: "usado", scanned_at: "2026-12-13T14:05:00Z" }, "RS-3483", INFO, NOW)).toMatchObject({ tone: "warn", title: "Ya registrado" });
  });

  it("pide el deslinde y no valida con pases vencidos o sin descargar", () => {
    expect(validateOffline({ ...PASS, waiver: "falta_tutor" }, "RS-3483", INFO, NOW).title).toBe("Falta el deslinde");
    expect(validateOffline(PASS, "RS-3483", null, NOW).title).toBe("Sin pases guardados");
    expect(validateOffline(PASS, "RS-3483", INFO, Date.parse("2026-12-15T12:00:00Z")).title).toBe("Pases desactualizados");
    expect(validateOffline(PASS, "RS-3483", { ...INFO, enabled: false }, NOW).tone).toBe("warn");
  });
});
