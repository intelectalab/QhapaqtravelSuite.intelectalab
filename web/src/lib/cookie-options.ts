export const SECURE_COOKIES = process.env.NODE_ENV === "production";

export function privateCookie(maxAge: number, path = "/") {
  return { httpOnly: true, sameSite: "lax" as const, secure: SECURE_COOKIES, path, maxAge };
}

export function preferenceCookie(maxAge: number) {
  return { sameSite: "lax" as const, secure: SECURE_COOKIES, path: "/", maxAge };
}
