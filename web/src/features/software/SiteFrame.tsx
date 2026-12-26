import Link from "next/link";
import { currentProduct } from "@/lib/server/brand";
import { type ReactNode, Suspense } from "react";
import { SITE_LINKS, TRIAL_HREF } from "@/lib/software";
import { LandingPopups } from "./blog/LandingPopups";
import { NewsletterForm } from "./blog/NewsletterForm";
import { getLandingSite } from "./content/server";
import { hasAgencySession } from "./data";
import { DemoTour, type TourText } from "./DemoTour";
import { KipuChat } from "./KipuChat";
import { SiteBrand, SiteHeader } from "./SiteHeader";
import { landingFonts } from "./site-fonts";
import "./site.css";

const LEGAL_LINKS = [
  { href: "/software/legal/terminos", label: "Términos del servicio" },
  { href: "/software/legal/privacidad", label: "Privacidad" },
];

function FooterColumn({ title, links }: { title: string; links: { href: string; label: string }[] }) {
  return (
    <div>
      <p className="text-[15px] font-semibold text-title">{title}</p>
      <ul className="mt-3 grid gap-2">
        {links.map((link) => (
          <li key={link.href}>
            <Link href={link.href} className="inline-block py-0.5 text-[15px] text-fg-2 underline-offset-4 hover:text-fg hover:underline">
              {link.label}
            </Link>
          </li>
        ))}
      </ul>
    </div>
  );
}

export async function SiteFrame({ children }: { children: ReactNode }) {
  const [signedIn, product, site] = await Promise.all([hasAgencySession(), currentProduct(), getLandingSite()]);
  const menu = site.section("general", "menu");
  const footer = site.section("general", "pie");
  const texts = { links: SITE_LINKS.map((link) => ({ href: link.href, label: menu.text(link.key) })), signIn: menu.text("ingresar"), panel: menu.text("panel"), trial: menu.text("probar") };

  return (
    <div className={`landing ${landingFonts} flex min-h-dvh flex-col overflow-x-clip bg-bg`}>
      <SiteHeader signedIn={signedIn} menu={texts} />
      <main className="flex-1">{children}</main>
      <footer className="border-t border-line bg-surface">
        <div className="mx-auto grid max-w-[1152px] grid-cols-[minmax(0,1fr)] gap-10 px-5 py-11 sm:px-8 md:grid-cols-2 lg:grid-cols-[1.25fr_0.8fr_0.8fr_1.35fr]">
          <div className="max-w-sm">
            <div className="w-fit">
              <SiteBrand />
            </div>
            <p className="mt-4 text-[15px] leading-relaxed text-fg-2">{footer.text("descripcion")}</p>
          </div>
          <FooterColumn title={footer.text("producto")} links={texts.links} />
          <FooterColumn title={footer.text("cuenta")} links={[{ href: signedIn ? "/dashboard" : "/login", label: signedIn ? texts.panel : texts.signIn }, { href: TRIAL_HREF, label: footer.text("prueba") }, ...LEGAL_LINKS]} />
          <div>
            <p className="text-[15px] font-semibold text-title">{footer.text("boletin_titulo")}</p>
            <p className="mb-3 mt-3 text-[15px] text-fg-2">{footer.text("boletin_texto")}</p>
            <NewsletterForm source="pie" />
          </div>
        </div>
        <div className="border-t border-line">
          <div className="mx-auto flex max-w-[1152px] flex-wrap items-center justify-between gap-3 px-5 py-4 text-[14px] text-fg-3 sm:px-8">
            <span>© {new Date().getFullYear()} {product.legal_name}</span>
            <nav aria-label="Legal" className="flex gap-4">
              {LEGAL_LINKS.map((link) => (
                <Link key={link.href} href={link.href} className="underline-offset-4 hover:text-fg hover:underline">
                  {link.label}
                </Link>
              ))}
            </nav>
          </div>
        </div>
      </footer>
      <LandingPopups signedIn={signedIn} />
      <KipuChat />
      <Suspense fallback={null}>
        <DemoTour texts={site.section("inicio", "recorrido").rows<TourText>("pasos")} />
      </Suspense>
    </div>
  );
}
