import { cookies } from "next/headers";
import type { NextRequest } from "next/server";
import { apiFetch } from "@/lib/server/api";
import { redirectTo } from "@/lib/server/redirect";
import { cartHeaders, siteBase, siteRequestHeaders } from "@/lib/server/site";
import { cartCookie, cartCurrency, SITE_CURRENCY_COOKIE, siteHref, type SiteCart } from "@/lib/site";
import { preferenceCookie, privateCookie } from "@/lib/cookie-options";

const CART_DAYS = 30;

const CURRENCY_DAYS = 365;

export async function GET(request: NextRequest, { params }: RouteContext<"/sitio/[agencia]/carrito/widget/[code]">) {
  const { agencia, code } = await params;
  const store = await cookies();
  const base = await siteBase(agencia);
  const result = /^WHO-\d+$/.test(code)
    ? await apiFetch<{ token: string; cart: SiteCart; payment_mode?: string | null }>("/public/carts", { method: "POST", auth: false, body: { handoff: code }, headers: await siteRequestHeaders(agencia, cartHeaders(store.get(cartCookie(agencia))?.value)) })
    : null;

  if (!result?.ok || !result.data) return redirectTo(request, siteHref(base, "/carrito"));

  store.set(cartCookie(agencia), result.data.token, privateCookie(CART_DAYS * 86_400));
  const currency = cartCurrency(result.data.cart);
  if (currency) store.set(SITE_CURRENCY_COOKIE, currency, preferenceCookie(CURRENCY_DAYS * 86_400));
  const mode = result.data.payment_mode;
  return redirectTo(request, siteHref(base, mode && mode !== "total" ? `/checkout?modo=${encodeURIComponent(mode)}` : "/checkout"));
}
