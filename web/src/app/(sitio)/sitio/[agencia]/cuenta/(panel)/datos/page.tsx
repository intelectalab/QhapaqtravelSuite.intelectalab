import { StatusBadge } from "@/components/ui/Badge";
import { siteStatusLabel } from "@/lib/site-values";
import { ArcoForm, ProfileForm } from "@/features/site/Account";
import { formatDate } from "@/lib/format";
import { getSiteText, requireAccount, siteLocale } from "@/lib/server/site";
import type { AccountMe } from "@/lib/site";
import { DATE_LOCALE } from "@/lib/site-i18n";

export default async function AccountDataPage({ params }: PageProps<"/sitio/[agencia]/cuenta/datos">) {
  const { agencia } = await params;
  const [me, site, locale] = await Promise.all([requireAccount<AccountMe>(agencia, "/me"), getSiteText(agencia), siteLocale()]);
  const t = site.account.data;
  const day = (iso: string) => formatDate(iso, "short", DATE_LOCALE[locale]);

  return (
    <>
      <section className="rounded-card border border-line bg-surface p-5 shadow-card">
        <h2 className="text-[17px] font-bold tracking-tight text-fg">{t.title}</h2>
        <p className="mb-4 text-[13px] text-fg-3">{t.signedAs(me.login_email, me.code)}</p>
        <ProfileForm me={me} />
      </section>

      {!me.passenger && (
        <section className="rounded-card border border-line bg-surface p-5 shadow-card">
          <h2 className="text-[17px] font-bold tracking-tight text-fg">{t.rightsTitle}</h2>
          <p className="mb-4 text-[13px] leading-relaxed text-fg-3">{t.rightsBody}</p>
          <ArcoForm types={me.arco_types} />
          {me.arco_requests.length > 0 && (
            <ul className="mt-5 grid gap-2 border-t border-line pt-4">
              {me.arco_requests.map((request) => (
                <li key={request.code} className="flex flex-wrap items-center justify-between gap-2 text-[13.5px]">
                  <span>
                    <b className="font-semibold text-fg">{request.subject}</b>
                    <span className="block text-[12px] text-fg-3">
                      {t.sent(request.code, day(request.created_at))}
                      {request.due_date ? t.replyBy(day(request.due_date)) : ""}
                    </span>
                  </span>
                  <StatusBadge status={request.status} label={siteStatusLabel(locale, request.status)} />
                </li>
              ))}
            </ul>
          )}
        </section>
      )}
    </>
  );
}
