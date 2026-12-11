import type { Metadata } from "next";
import { UnsubscribeForm } from "@/features/site/Account";
import { getSiteText } from "@/lib/server/site";
import { AuthFrame } from "../../cuenta/AuthFrame";

export async function generateMetadata({ params }: PageProps<"/sitio/[agencia]/boletin/baja">): Promise<Metadata> {
  const { agencia } = await params;
  return { title: (await getSiteText(agencia)).account.newsletter.unsubscribeMeta, robots: { index: false, follow: false } };
}

export default async function NewsletterUnsubscribePage({ params, searchParams }: PageProps<"/sitio/[agencia]/boletin/baja">) {
  const [{ agencia }, { token }] = await Promise.all([params, searchParams]);
  const t = (await getSiteText(agencia)).account;

  return (
    <AuthFrame eyebrow={t.newsletter.eyebrow} title={t.newsletter.unsubscribeTitle} description={t.newsletter.unsubscribeDescription} perks={t.perks}>
      <UnsubscribeForm token={typeof token === "string" ? token : ""} />
    </AuthFrame>
  );
}
