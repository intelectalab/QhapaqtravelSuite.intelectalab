import type { Metadata } from "next";
import { Geist, Geist_Mono } from "next/font/google";
import { headers } from "next/headers";
import Script from "next/script";
import { LogoProvider, ProductProvider } from "@/components/shell/BrandMark";
import { Toaster } from "@/components/ui/Toast";
import { logoIcon } from "@/lib/brand";
import { NONCE_HEADER } from "@/lib/security-headers";
import { currentBrand } from "@/lib/server/brand";
import { THEME_BOOT_SCRIPT } from "@/lib/theme";
import "./globals.css";

const geistSans = Geist({ variable: "--font-geist-sans", subsets: ["latin"] });
const geistMono = Geist_Mono({ variable: "--font-geist-mono", subsets: ["latin"] });

export async function generateMetadata(): Promise<Metadata> {
  const { logo, product } = await currentBrand();
  return {
    title: { default: product.name, template: `%s · ${product.name}` },
    description: "Gestión integral para agencias de viajes y operadores turísticos.",
    applicationName: product.name,
    icons: { icon: { url: logoIcon(logo), type: "image/svg+xml" } },
  };
}

export default async function RootLayout({ children }: LayoutProps<"/">) {
  const [nonce, { logo, product }] = await Promise.all([headers().then((list) => list.get(NONCE_HEADER) ?? undefined), currentBrand()]);
  return (
    <html lang="es" data-theme="light" suppressHydrationWarning className={`${geistSans.variable} ${geistMono.variable}`}>
      <body suppressHydrationWarning>
        <Script id="theme-boot" strategy="beforeInteractive" nonce={nonce}>
          {THEME_BOOT_SCRIPT}
        </Script>
        <LogoProvider mark={logo}>
          <ProductProvider product={product}>{children}</ProductProvider>
        </LogoProvider>
        <Toaster />
      </body>
    </html>
  );
}
