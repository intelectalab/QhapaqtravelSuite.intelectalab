import { siteHeaders } from "../src/config";

describe("agencia del pasajero", () => {
  it("usa la clave pública del sitio cuando la build la trae", () => {
    expect(siteHeaders("pk_live_ah_7Qm2x9LkR4", "andes.localhost")).toEqual({ "X-KipuControl-Key": "pk_live_ah_7Qm2x9LkR4" });
  });

  it("usa el host de la agencia en desarrollo local", () => {
    expect(siteHeaders("", "andes.localhost")).toEqual({ "X-Forwarded-Host": "andes.localhost" });
  });

  it("no manda cabecera sin datos de la agencia", () => {
    expect(siteHeaders(" ", "")).toEqual({});
  });
});
