import { describe, expect, it } from "vitest";
import { preferenceCookie, privateCookie } from "./cookie-options";

describe("cookie-options", () => {
  it("las cookies privadas no se leen desde el navegador y van por todo el sitio", () => {
    expect(privateCookie(3600)).toMatchObject({ httpOnly: true, sameSite: "lax", path: "/", maxAge: 3600 });
    expect(privateCookie(60, "/plataforma").path).toBe("/plataforma");
  });

  it("las preferencias se pueden leer desde el navegador", () => {
    expect(preferenceCookie(60)).not.toHaveProperty("httpOnly");
    expect(preferenceCookie(60)).toMatchObject({ sameSite: "lax", path: "/" });
  });

  it("ambas marcan secure igual que la cookie de sesión", () => {
    expect(privateCookie(1).secure).toBe(process.env.NODE_ENV === "production");
    expect(preferenceCookie(1).secure).toBe(process.env.NODE_ENV === "production");
  });
});
