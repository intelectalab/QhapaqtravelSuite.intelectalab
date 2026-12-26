import type { Metadata } from "next";
import { productText } from "@/lib/server/brand";
import { getLegalText } from "@/features/software/content/legal-server";
import { LegalDocument } from "@/features/software/LegalDocument";
import { landingAlternates } from "@/lib/landing-seo";
import { softwareOrigin } from "@/lib/server/landing-content";

const VERSION = /^[\d.]{1,20}$/;

type Search = PageProps<"/software/legal/terminos">["searchParams"];

const versionOf = async (search: Search) => {
  const { version } = await search;
  return typeof version === "string" && VERSION.test(version) ? version : undefined;
};

export async function generateMetadata({ searchParams }: PageProps<"/software/legal/terminos">): Promise<Metadata> {
  const text = await getLegalText("terminos", await versionOf(searchParams));
  return { title: text.title, description: await productText(text.summary), alternates: landingAlternates(`${await softwareOrigin()}/software/legal/terminos`), ...(text.is_current ? {} : { robots: { index: false } }) };
}

export default async function TermsPage({ searchParams }: PageProps<"/software/legal/terminos">) {
  return <LegalDocument text={await getLegalText("terminos", await versionOf(searchParams))} current="terminos" />;
}
