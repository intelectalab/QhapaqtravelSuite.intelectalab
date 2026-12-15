import type { Metadata } from "next";
import { headers } from "next/headers";
import { Globe2 } from "lucide-react";
import { ProductText } from "@/components/shell/BrandMark";
import { hostname } from "@/lib/site-host";

export const metadata: Metadata = { title: "Dominio sin configurar", robots: { index: false, follow: false } };

export default async function UnknownDomainPage() {
  const store = await headers();
  const host = hostname(store.get("x-forwarded-host") ?? store.get("host"));

  return (
    <main className="grid min-h-[70vh] place-items-center px-5 py-16" data-testid="dominio-sin-configurar">
      <section className="lift w-full max-w-[560px] rounded-card border border-line bg-surface p-8 text-center shadow-card">
        <span className="mx-auto grid size-14 place-items-center rounded-2xl bg-surface-2 text-accent">
          <Globe2 size={26} />
        </span>
        <h1 className="mt-5 text-[24px] font-bold tracking-tight text-fg">Este dominio aún no está configurado</h1>
        {host && <p className="mt-2 font-mono text-[13.5px] text-fg-2">{host}</p>}
        <p className="mt-4 text-[14.5px] leading-relaxed text-fg-2">
          <ProductText text="La dirección llega a {producto}, pero ninguna agencia la tiene registrada y verificada." />
        </p>
        <div className="mt-6 grid gap-2 rounded-xl bg-surface-2 px-4 py-3.5 text-left text-[13px] text-fg-2">
          <p>
            <b className="text-fg">Si eres la agencia dueña del dominio:</b> regístralo en Canales › Dominio y SEO y crea los registros DNS que te indica esa pantalla.
          </p>
          <p>
            <b className="text-fg">Si lo acabas de registrar:</b> la propagación del DNS puede tardar algunas horas; la verificación se hace sola.
          </p>
        </div>
      </section>
    </main>
  );
}
