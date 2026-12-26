"use client";

import { Menu, Moon, Sun, X } from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState } from "react";
import { BrandMark, useLogoMark, useProduct } from "@/components/shell/BrandMark";
import { Button } from "@/components/ui/Button";
import { cn } from "@/lib/cn";
import { DEFAULT_LOGO, DEFAULT_PRODUCT } from "@/lib/brand";
import { TRIAL_HREF } from "@/lib/software";
import { applyTheme, parseTheme, THEME_STORAGE_KEY, type Theme } from "@/lib/theme";
import { useStoredValue } from "@/lib/useStoredValue";

const keepTheme = (theme: Theme) => theme;

export function SiteBrand() {
  const product = useProduct();
  const official = useLogoMark() === DEFAULT_LOGO && product.name === DEFAULT_PRODUCT.name;
  return (
    <Link href="/" className="flex flex-none items-center gap-2.5 rounded-[6px] bg-white dark:px-2 dark:py-1" aria-label={`${product.name}, inicio`}>
      {official ? (
        <Image src="/marca/kipucontrol-horizontal.png" alt="" width={540} height={105} priority className="h-[34px] w-auto sm:h-[36px]" />
      ) : (
        <>
          <BrandMark size={38} />
          <b className="text-[18px] font-bold text-[#023577]">{product.name}</b>
        </>
      )}
    </Link>
  );
}

function ThemeSwitch() {
  const [theme, storeTheme] = useStoredValue(THEME_STORAGE_KEY, parseTheme, keepTheme);
  const label = theme === "dark" ? "Usar tema claro" : "Usar tema oscuro";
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
      className="grid h-10 w-10 flex-none place-items-center rounded-xl text-fg-2 transition hover:bg-surface-2 hover:text-fg"
    >
      {theme === "dark" ? <Sun size={18} /> : <Moon size={18} />}
    </button>
  );
}

export interface MenuTexts {
  links: { href: string; label: string }[];
  signIn: string;
  panel: string;
  trial: string;
}

export function SiteHeader({ signedIn, menu }: { signedIn: boolean; menu: MenuTexts }) {
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const access = signedIn ? { href: "/dashboard", label: menu.panel } : { href: "/login", label: menu.signIn };

  return (
    <header className="sticky top-0 z-40 border-b border-line bg-surface">
      <div className="mx-auto flex h-16 max-w-[1152px] items-center gap-4 px-5 sm:px-8">
        <SiteBrand />
        <nav aria-label="Secciones" className="ml-6 hidden items-center gap-1 lg:flex">
          {menu.links.map((link) => {
            const active = pathname === link.href || pathname.startsWith(`${link.href}/`);
            return (
              <Link key={link.href} href={link.href} aria-current={active ? "page" : undefined} className={cn("px-3 py-2 text-[15px] underline-offset-8 transition-colors hover:text-fg hover:underline", active ? "font-semibold text-title underline decoration-2" : "text-fg-2")}>
                {link.label}
              </Link>
            );
          })}
        </nav>
        <div className="ml-auto flex items-center gap-1.5">
          <ThemeSwitch />
          <Button href={access.href} variant="ghost" className="text-[15px] max-md:hidden">
            {access.label}
          </Button>
          {!signedIn && (
            <Button href={TRIAL_HREF} variant="primary" className="h-10 rounded-[6px]! text-[15px] max-sm:hidden">
              {menu.trial}
            </Button>
          )}
          <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-label={open ? "Cerrar menú" : "Abrir menú"} className="grid h-11 w-11 place-items-center rounded-[6px] text-fg-2 transition hover:bg-surface-2 lg:hidden">
            {open ? <X size={24} /> : <Menu size={24} />}
          </button>
        </div>
      </div>
      {open && (
        <nav aria-label="Secciones" className="border-t border-line px-5 pb-5 sm:px-8 lg:hidden">
          <ul>
            {menu.links.map((link) => (
              <li key={link.href} className="border-b border-line">
                <Link href={link.href} onClick={() => setOpen(false)} className={cn("flex min-h-[52px] items-center text-[18px]", pathname === link.href ? "font-semibold text-title" : "text-fg")}>
                  {link.label}
                </Link>
              </li>
            ))}
          </ul>
          <div className="mt-4 grid grid-cols-2 gap-3">
            <Button href={access.href} variant="secondary" className="border-fg-3/50! h-12 rounded-[6px]! text-[16px]">
              {access.label}
            </Button>
            {!signedIn && (
              <Button href={TRIAL_HREF} variant="primary" className="h-12 rounded-[6px]! text-[16px]">
                {menu.trial}
              </Button>
            )}
          </div>
        </nav>
      )}
    </header>
  );
}
