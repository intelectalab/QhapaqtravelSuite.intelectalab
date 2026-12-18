import { NextResponse, type NextRequest } from "next/server";
import { AGENCY_PREVIEW_RETURN, PREVIEW_BACK_COOKIE, previewBack } from "@/lib/agency-preview";
import { REALMS, foreignSession, realmFor } from "@/lib/realms";
import { DOCUMENT_LANG_HEADER, SITE_PATH_HEADER, documentLang } from "@/lib/site-alternates";
import { SITE_LOCALE_COOKIE, SITE_LOCALES } from "@/lib/site-i18n";
import { TEMPLATE_PREVIEW_COOKIE, TEMPLATE_PREVIEW_SECONDS, templatePreviewToken } from "@/lib/templatePreview";
import { FRAMEABLE_PREFIX, HSTS_HEADER, META_SIGNUP_PATH, META_SIGNUP_SOURCES, NONCE_HEADER, WIDGET_ASSETS_PREFIX, WIDGET_PREFIX, contentSecurityPolicy, createNonce, isSecureRequest, mergeSources } from "@/lib/security-headers";
import { showcasePath } from "@/lib/showcase-host";
import { SITE_AGENCY_HEADER, UNKNOWN_HOST_PATH, platformOrigin, routeForHost, type SiteRoute } from "@/lib/site-host";
import { paymentSources } from "@/lib/payment-csp";
import { tagSources } from "@/lib/tag-csp";
import { widgetAncestors } from "@/lib/widget-ancestors";
import { privateCookie } from "@/lib/cookie-options";

export async function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  if (pathname.startsWith(WIDGET_ASSETS_PREFIX)) {
    const response = NextResponse.next();
    response.headers.set("Access-Control-Allow-Origin", "*");
    response.headers.set("Cross-Origin-Resource-Policy", "cross-origin");
    return response;
  }
  const host = request.headers.get("x-forwarded-host") ?? request.headers.get("host");
  const site = showcasePath(host, pathname) ? null : await routeForHost(host, pathname);
  const effective = site?.kind === "rewrite" ? site.path : site?.kind === "unknown" ? UNKNOWN_HOST_PATH : pathname;
  const nonce = createNonce();
  const widget = pathname.startsWith(WIDGET_PREFIX);
  const ancestors = widget ? await widgetAncestors(request.nextUrl.searchParams.get("key"), request.headers.get("host")) : [];
  const secure = isSecureRequest(request.headers.get("x-forwarded-proto"), request.nextUrl.protocol);
  const payment = await paymentSources(effective, host, request.cookies.get(REALMS.agency.session)?.value ?? null);
  const tags = await tagSources(effective);
  const extra = effective === META_SIGNUP_PATH || effective.startsWith(`${META_SIGNUP_PATH}/`) ? mergeSources(payment, META_SIGNUP_SOURCES) : mergeSources(payment, tags);
  const policy = contentSecurityPolicy(nonce, widget || effective.startsWith(FRAMEABLE_PREFIX), ancestors, secure, extra);
  const response = route(request, nonce, policy, site);
  response.headers.set("Content-Security-Policy", policy);
  if (secure) response.headers.set(HSTS_HEADER.key, HSTS_HEADER.value);
  return response;
}

function forwardedHeaders(request: NextRequest, nonce: string, policy: string, agency: string | null): Headers {
  const headers = new Headers(request.headers);
  headers.delete(SITE_AGENCY_HEADER);
  headers.delete(DOCUMENT_LANG_HEADER);
  headers.delete(SITE_PATH_HEADER);
  if (agency) headers.set(SITE_AGENCY_HEADER, agency);
  headers.set(NONCE_HEADER, nonce);
  headers.set("Content-Security-Policy", policy);
  return headers;
}

function route(request: NextRequest, nonce: string, policy: string, site: SiteRoute) {
  const { search } = request.nextUrl;
  const host = request.headers.get("x-forwarded-host") ?? request.headers.get("host");
  const showcase = showcasePath(host, request.nextUrl.pathname);
  if (showcase) {
    return NextResponse.rewrite(new URL(`${showcase}${search}`, request.url), { request: { headers: forwardedHeaders(request, nonce, policy, null) } });
  }
  if (site?.kind === "redirect") return NextResponse.redirect(new URL(`${site.path}${search}`, request.url));
  if (site?.kind === "platform") return NextResponse.redirect(new URL(`${site.path}${search}`, platformOrigin(host, request.nextUrl.protocol)));
  if (site?.kind === "unknown") return NextResponse.rewrite(new URL(UNKNOWN_HOST_PATH, request.url), { status: 404, request: { headers: forwardedHeaders(request, nonce, policy, null) } });
  const pathname = site?.kind === "rewrite" ? site.path : request.nextUrl.pathname;
  const realm = REALMS[realmFor(pathname)];
  const hasSession = request.cookies.has(realm.session);
  const mfaPending = request.cookies.has(realm.mfa);
  const isPublic = pathname === "/" || realm.publicPaths.some((path) => pathname === path || pathname.startsWith(`${path}/`));
  const isEntry = pathname === realm.login || pathname === realm.mfaPage;

  const previewReturn = realm === REALMS.agency ? request.cookies.get(AGENCY_PREVIEW_RETURN)?.value : undefined;
  if (!hasSession && previewReturn) {
    const restored = NextResponse.redirect(new URL(previewBack(request.cookies.get(PREVIEW_BACK_COOKIE)?.value), request.url));
    restored.cookies.delete({ name: AGENCY_PREVIEW_RETURN, path: "/" });
    restored.cookies.delete({ name: PREVIEW_BACK_COOKIE, path: "/" });
    restored.cookies.set(realm.session, previewReturn, { httpOnly: true, sameSite: "lax", secure: process.env.NODE_ENV === "production", path: realm.path, maxAge: 60 * 60 * realm.hours });
    return restored;
  }

  const foreign = !hasSession && foreignSession(realmFor(pathname), (cookie) => request.cookies.has(cookie));

  if (!hasSession && !isPublic && !foreign) {
    const url = new URL(realm.login, request.url);
    if (pathname !== "/" && pathname !== realm.home && pathname !== realm.mfaPage) url.searchParams.set("next", `${pathname}${search}`);
    return NextResponse.redirect(url);
  }

  if (hasSession && mfaPending && pathname !== realm.mfaPage && pathname !== realm.logout) {
    return NextResponse.redirect(new URL(realm.mfaPage, request.url));
  }

  if (hasSession && !mfaPending && isEntry) {
    return NextResponse.redirect(new URL(realm.home, request.url));
  }

  const lang = request.nextUrl.searchParams.get("lang");
  const locale = pathname.startsWith("/sitio/") && lang && (SITE_LOCALES as string[]).includes(lang) ? lang : null;
  if (locale) request.cookies.set(SITE_LOCALE_COOKIE, locale);
  const preview = pathname.startsWith("/sitio/") ? templatePreviewToken(request.nextUrl.searchParams.get("preview")) : null;
  if (preview) request.cookies.set(TEMPLATE_PREVIEW_COOKIE, preview);
  const headers = forwardedHeaders(request, nonce, policy, site?.kind === "rewrite" ? site.agency : null);
  const documentLocale = documentLang(pathname, lang, request.cookies.get(SITE_LOCALE_COOKIE)?.value);
  if (documentLocale) {
    headers.set(DOCUMENT_LANG_HEADER, documentLocale);
    headers.set(SITE_PATH_HEADER, pathname);
  }
  const response = site?.kind === "rewrite" ? NextResponse.rewrite(new URL(`${site.path}${search}`, request.url), { request: { headers } }) : NextResponse.next({ request: { headers } });
  if (locale) response.cookies.set(SITE_LOCALE_COOKIE, locale, { path: "/", maxAge: 60 * 60 * 24 * 365, sameSite: "lax" });
  if (preview) response.cookies.set(TEMPLATE_PREVIEW_COOKIE, preview, privateCookie(TEMPLATE_PREVIEW_SECONDS));
  return response;
}

export const config = {
  matcher: ["/((?!_next/static|_next/image|favicon.ico|.*\\.(?:svg|png|jpg|jpeg|webp|ico)$).*)"],
};
