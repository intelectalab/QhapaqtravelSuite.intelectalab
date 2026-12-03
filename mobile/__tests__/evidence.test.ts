jest.mock("expo-sqlite", () => ({ openDatabaseAsync: jest.fn() }));
jest.mock("expo-crypto", () => ({ getRandomValues: (bytes: Uint8Array) => bytes, digest: jest.fn(), CryptoDigestAlgorithm: { SHA256: "SHA-256" } }));
jest.mock("expo-secure-store", () => ({ getItemAsync: jest.fn(), setItemAsync: jest.fn(), deleteItemAsync: jest.fn() }));
jest.mock("expo-file-system", () => ({ File: jest.fn() }));
jest.mock("expo-image-manipulator", () => ({ ImageManipulator: { manipulate: jest.fn() }, SaveFormat: { JPEG: "jpeg" } }));
jest.mock("expo-image-picker", () => ({ requestCameraPermissionsAsync: jest.fn(), launchCameraAsync: jest.fn() }));

import { uploadHeaders, withUpload } from "../src/data/evidence";

describe("cabeceras de la subida firmada", () => {
  it("convierte las listas de la firma en texto y quita Host", () => {
    const signed = { Host: ["storage.test"], "x-amz-acl": ["private", "extra"], "Content-Type": "image/jpeg", vacia: [] };
    expect(uploadHeaders("image/jpeg", signed)).toEqual({ "Content-Type": "image/jpeg", "x-amz-acl": "private, extra" });
  });

  it("acepta una respuesta sin cabeceras", () => {
    expect(uploadHeaders("image/jpeg", undefined)).toEqual({ "Content-Type": "image/jpeg" });
  });
});

describe("fotos de la incidencia", () => {
  it("agrega la foto subida a la incidencia pendiente sin repetirla", () => {
    const payload = JSON.stringify({ type: "Transporte", severity: "alta", title: "Bus averiado", upload_ids: [] });
    const once = withUpload(payload, "u-1");
    const twice = withUpload(withUpload(once, "u-2"), "u-1");
    expect(JSON.parse(twice)).toMatchObject({ title: "Bus averiado", upload_ids: ["u-1", "u-2"] });
  });
});
