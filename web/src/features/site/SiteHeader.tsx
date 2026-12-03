"use client";

import { Clock3, Heart, Mail, Menu, MessageCircle, MessageSquareText, Moon, ShoppingBag, Sun, UserRound, X } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, useTransition } from "react";
import { setSiteLocale } from "@/app/(sitio)/sitio/[agencia]/actions";
import { cn } from "@/lib/cn";
import { WISHLIST_STORAGE_KEY } from "@/lib/site";
import { trackSiteEvent } from "@/lib/site-analytics";
import { LOCALE_NAME, SITE_LOCALES } from "@/lib/site-i18n";
import { applyTheme, parseTheme, THEME_STORAGE_KEY, type Theme } from "@/lib/theme";
import { useStoredValue } from "@/lib/useStoredValue";
import { DEFAULT_BRAND, LOGO_HEIGHT, siteLogos, type SiteNavLinkId } from "@/lib/site-design";
import { useSite } from "./SiteContext";
import { CurrencySwitch } from "./SiteMoney";

const keepTheme = (theme: Theme) => theme;

const parseWishlistCount = (raw: string | null): number => {
  try {
    const value = JSON.parse(raw ?? "[]");
    return Array.isArray(value) ? value.length : 0;
  } catch {
    return 0;
  }
};

const keepCount = (value: number) => String(value);

const LINK_PATHS: Record<SiteNavLinkId, string> = {
  destinations: "/destinos",
  tours: "/tours?tipo=tours",
  packages: "/tours?tipo=paquetes",
  experiences: "/tours?tipo=experiencias",
  transfers: "/tours?tipo=traslados",
  offers: "/ofertas",
  tailored: "/viajes-a-medida",
  contact: "/contacto",
};

const DEFAULT_LINKS = (Object.keys(LINK_PATHS) as SiteNavLinkId[]).map((id) => ({ id, visible: true }));

function LocaleSwitch({ variant = "header" }: { variant?: "header" | "bar" }) {
  const { locale, t } = useSite();
  const router = useRouter();
  const [pending, start] = useTransition();
  return (
    <div role="group" aria-label={t.header.language} className={cn("items-center border border-line p-0.5 transition-opacity", variant === "bar" ? "flex h-7 rounded-lg" : "flex h-10 rounded-xl xl:hidden", pending && "opacity-60")}>
      {SITE_LOCALES.map((option) => (
        <button
          key={option}
          type="button"
          lang={option}
          aria-pressed={locale === option}
          title={LOCALE_NAME[option]}
          data-testid={`${variant === "bar" ? "site-bar-locale" : "site-locale"}:${option}`}
          onClick={() => {
            if (option === locale) return;
            trackSiteEvent("select_language", { language: option, previous: locale });
            start(async () => {
              await setSiteLocale(option);
              router.refresh();
            });
          }}
          className={cn("h-full font-bold uppercase tracking-wide transition", variant === "bar" ? "rounded-md px-2 text-[11px]" : "rounded-[9px] px-2.5 text-[12px]", locale === option ? "bg-brand text-brand-fg" : "text-fg-3 hover:text-fg")}
        >
          {option}
        </button>
      ))}
    </div>
  );
}

export function AgencyMark({ name, initials, logo, inverted = false }: { name: string; initials: string; logo: string | null; inverted?: boolean }) {
  const { href, t, design, base } = useSite();
  const brand = design?.brand ?? DEFAULT_BRAND;
  const logos = siteLogos(design, base, logo);
  const height = LOGO_HEIGHT[brand.logo_size];
  const picture = (src: string, className?: string) => <Image src={src} alt="" unoptimized width={480} height={160} data-testid="site-logo" className={cn("w-auto max-w-[200px] object-contain object-left transition-transform duration-300 group-hover:scale-[1.03]", className)} style={{ height }} />;
  const withName = brand.show_name || !logos.light;
  return (
    <Link href={href()} className="group flex min-w-0 items-center gap-2.5" aria-label={t.header.home(name)}>
      {logos.light && logos.dark ? (
        inverted ? (
          picture(logos.dark, "flex-none")
        ) : (
          <span className="flex-none">
            {picture(logos.light, "dark:hidden")}
            {picture(logos.dark, "hidden dark:block")}
          </span>
        )
      ) : (
        <span className="relative grid h-10 w-10 flex-none place-items-center overflow-hidden rounded-xl bg-brand text-[13px] font-bold tracking-wide text-brand-fg shadow-[0_8px_18px_-10px_var(--brand)] transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-105">
          {initials}
          <span aria-hidden className="brand-band absolute inset-x-0 bottom-0 h-[3px] opacity-80" />
        </span>
      )}
      {withName && (
        <span className="min-w-0 leading-tight">
          <b className={cn("block truncate text-[16px] font-bold tracking-tight", inverted ? "text-white" : "text-fg")}>{name}</b>
          <span className={cn("block truncate text-[10.5px] font-medium tracking-[0.14em]", inverted ? "text-white/60" : "text-fg-3")}>{t.header.tagline}</span>
        </span>
      )}
    </Link>
  );
}

function ThemeSwitch() {
  const { t } = useSite();
  const [theme, storeTheme] = useStoredValue(THEME_STORAGE_KEY, parseTheme, keepTheme);
  const label = theme === "dark" ? t.header.lightTheme : t.header.darkTheme;
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      onClick={() => {
        const next: Theme = theme === "dark" ? "light" : "dark";
        applyTheme(next);
        storeTheme(next);
      }}
      className="grid h-10 w-10 flex-none place-items-center rounded-xl text-fg-2 transition hover:rotate-12 hover:bg-surface-2 hover:text-fg"
    >
      {theme === "dark" ? <Sun size={18} /> : <Moon size={18} />}
    </button>
  );
}

function WishlistLink({ saved }: { saved: number | null }) {
  const { href, t } = useSite();
  const [local] = useStoredValue(WISHLIST_STORAGE_KEY, parseWishlistCount, keepCount);
  const count = saved ?? local;
  return (
    <Link href={href(saved === null ? "/cuenta/ingresar?next=/cuenta/deseos" : "/cuenta/deseos")} aria-label={t.header.wishlist(count)} title={t.header.wishlist(count)} className="relative grid h-10 w-10 flex-none place-items-center rounded-xl text-fg-2 transition hover:-translate-y-0.5 hover:bg-surface-2 hover:text-bad">
      <Heart size={18} className={cn(count > 0 && "fill-[color-mix(in_srgb,var(--bad)_18%,transparent)] text-bad")} />
      {count > 0 && <span className="absolute -right-0.5 -top-0.5 grid h-[18px] min-w-[18px] place-items-center rounded-full bg-bad px-1 text-[10.5px] font-bold text-white">{count}</span>}
    </Link>
  );
}

export function SiteTopBar({ email, whatsapp, hours = null }: { email: string | null; whatsapp: string | null; hours?: string | null }) {
  const { t, design } = useSite();
  const empty = !email && !whatsapp && !hours;
  return (
    <div className={cn("border-b border-line bg-surface-2/60 text-[12px] text-fg-2", empty && "hidden xl:block")}>
      <div className="mx-auto flex h-8 max-w-[1240px] items-center gap-5 px-4 sm:px-8">
        {whatsapp && (
          <a href={whatsapp} target="_blank" rel="noopener noreferrer" onClick={() => trackSiteEvent("contact_whatsapp", { source: "topbar" })} className="inline-flex items-center gap-1.5 font-semibold transition hover:text-fg">
            <MessageCircle size={13} className="text-ok" />
            {t.header.whatsapp}
          </a>
        )}
        {email && (
          <a href={`mailto:${email}`} className="hidden items-center gap-1.5 transition hover:text-fg sm:inline-flex">
            <Mail size={13} className="text-fg-3" />
            {email}
          </a>
        )}
        {hours && (
          <span data-testid="site-hours" className="hidden items-center gap-1.5 md:inline-flex">
            <Clock3 size={13} className="text-fg-3" />
            {hours}
          </span>
        )}
        <div className="ml-auto hidden items-center gap-2 xl:flex">
          {(design?.nav?.show_locale ?? true) && <LocaleSwitch variant="bar" />}
          <CurrencySwitch variant="bar" />
        </div>
      </div>
    </div>
  );
}

export function SiteHeader({ name, initials, logo, wishlist = null }: { name: string; initials: string; logo: string | null; wishlist?: number | null }) {
  const { href, t, design } = useSite();
  const nav = design?.nav;
  const links = (nav?.links ?? DEFAULT_LINKS).filter((link) => link.visible && link.id in LINK_PATHS).map((link) => ({ path: LINK_PATHS[link.id], key: link.id }));
  const desktopLinks = links.filter((link) => link.key !== "tailored" || !(nav?.show_quote ?? true));
  const pathname = usePathname();
  const search = useSearchParams();
  const [open, setOpen] = useState(false);
  const [scrolled, setScrolled] = useState(false);

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 12);
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  const isActive = (path: string) => {
    const [route, query] = path.split("?");
    if (pathname !== href(route) && !pathname.startsWith(`${href(route)}/`)) return false;
    if (!query) return true;
    const [key, value] = query.split("=");
    return search.get(key) === value;
  };

  return (
    <header data-site-header data-scrolled={scrolled || open} className={cn("sticky top-0 z-40 transition-[background-color,box-shadow,border-color] duration-300", scrolled || open ? "border-b border-line bg-surface/90 shadow-[0_10px_30px_-24px_rgb(14_17_32/0.5)] backdrop-blur-md" : "border-b border-transparent bg-bg/60 backdrop-blur-sm")}>
      <div className="mx-auto flex h-[68px] max-w-[1240px] items-center gap-3 px-4 sm:px-8">
        <div className="min-w-0 xl:max-w-[240px] xl:flex-none">
          <AgencyMark name={name} initials={initials} logo={logo} />
        </div>
        <nav aria-label={t.header.sections} className="ml-4 hidden items-center gap-0.5 xl:flex">
          {desktopLinks.map((link) => {
            const active = isActive(link.path);
            return (
              <Link key={link.path} href={href(link.path)} className={cn("group relative whitespace-nowrap rounded-lg px-3 py-2 text-[13.5px] font-semibold transition-colors", active ? "text-fg" : "text-fg-2 hover:text-fg")}>
                {t.header.links[link.key]}
                <span aria-hidden data-site-nav-line className={cn("brand-line absolute inset-x-3 -bottom-0.5 h-[3px] origin-left rounded-full transition-transform duration-300", active ? "scale-x-100" : "scale-x-0 group-hover:scale-x-100")} />
              </Link>
            );
          })}
        </nav>
        <div className="ml-auto flex items-center gap-1.5">
          {(nav?.show_locale ?? true) && <LocaleSwitch />}
          <CurrencySwitch />
          {(nav?.show_theme ?? true) && <ThemeSwitch />}
          <Link href={href("/cuenta")} aria-label={t.header.account} title={t.header.account} className={cn("grid h-10 w-10 flex-none place-items-center rounded-xl transition hover:-translate-y-0.5 hover:bg-surface-2 hover:text-fg", pathname.startsWith(href("/cuenta")) ? "bg-surface-2 text-fg" : "text-fg-2")}>
            <UserRound size={18} />
          </Link>
          <WishlistLink saved={wishlist} />
          {(nav?.show_cart ?? true) && (
          <Link href={href("/carrito")} aria-label={t.header.cart} title={t.header.cartTitle} className="grid h-10 w-10 flex-none place-items-center rounded-xl text-fg-2 transition hover:-translate-y-0.5 hover:bg-surface-2 hover:text-fg">
            <ShoppingBag size={18} />
          </Link>
          )}
          {(nav?.show_quote ?? true) && (
          <Link href={href("/viajes-a-medida")} data-site-cta className="hidden h-10 items-center gap-2 rounded-control bg-brand px-4 text-[13.5px] font-semibold text-brand-fg shadow-[0_6px_16px_-8px_var(--brand)] transition hover:-translate-y-0.5 hover:brightness-110 sm:inline-flex">
            <MessageSquareText size={16} />
            {t.header.quote}
          </Link>
          )}
          <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-label={open ? t.header.closeMenu : t.header.openMenu} className="grid h-10 w-10 place-items-center rounded-xl text-fg-2 transition hover:bg-surface-2 hover:text-fg xl:hidden">
            {open ? <X size={20} /> : <Menu size={20} />}
          </button>
        </div>
      </div>
      {open && (
        <nav aria-label={t.header.mobileMenu} className="border-t border-line bg-surface px-4 pb-5 pt-3 xl:hidden">
          <ul className="grid gap-1">
            {links.map((link, index) => (
              <li key={link.path} className="animate-[rise-in_420ms_cubic-bezier(0.22,1,0.36,1)_backwards]" style={{ animationDelay: `${index * 40}ms` }}>
                <Link href={href(link.path)} onClick={() => setOpen(false)} className={cn("flex h-11 items-center rounded-xl px-3 text-[15px] font-semibold transition", isActive(link.path) ? "bg-surface-2 text-fg" : "text-fg-2 hover:bg-surface-2 hover:text-fg")}>
                  {t.header.links[link.key]}
                </Link>
              </li>
            ))}
          </ul>
          {(nav?.show_quote ?? true) && (
          <Link href={href("/viajes-a-medida")} onClick={() => setOpen(false)} data-site-cta className="mt-3 flex h-11 items-center justify-center gap-2 rounded-control bg-brand text-[14px] font-semibold text-brand-fg">
            <MessageSquareText size={16} />
            {t.header.quote}
          </Link>
          )}
        </nav>
      )}
    </header>
  );
}
