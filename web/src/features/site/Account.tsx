"use client";

import { CalendarHeart, CreditCard, Heart, Loader2, LogIn, LogOut, MailCheck, ReceiptText, Search, Ticket, UserRound } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useActionState, useState, useTransition, type ReactNode } from "react";
import { forgotAccount, loginAccount, logoutAccount, lookupOrder, registerAccount, requestTripLink, resendVerification, sendArcoRequest, toggleWish, unsubscribeNewsletter, updateAccount } from "@/app/(sitio)/sitio/[agencia]/actions";
import { SelectField } from "@/components/ui/SelectField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { cn } from "@/lib/cn";
import { IDLE, SITE_DOC_TYPES, WISHLIST_STORAGE_KEY, type AccountMe, type SiteFormState } from "@/lib/site";
import { siteCountries } from "@/lib/site-values";
import { trackSiteEvent } from "@/lib/site-analytics";
import { useStoredValue } from "@/lib/useStoredValue";
import { CheckBox, FormAlert } from "./FormBits";
import { Done, Section } from "./Forms";
import { useSite } from "./SiteContext";

const LOCALES = [{ value: "es", label: "Español" }, { value: "en", label: "English" }, { value: "pt", label: "Português" }, { value: "fr", label: "Français" }, { value: "de", label: "Deutsch" }];

const parseWishlist = (raw: string | null): string[] => {
  try {
    const value = JSON.parse(raw ?? "[]");
    return Array.isArray(value) ? value.filter((item): item is string => typeof item === "string") : [];
  } catch {
    return [];
  }
};

const serializeWishlist = (value: string[]) => JSON.stringify(value);

function useLocalWishlist() {
  return useStoredValue(WISHLIST_STORAGE_KEY, parseWishlist, serializeWishlist);
}

function SubmitButton({ pending, label, icon }: { pending: boolean; label: string; icon: ReactNode }) {
  return (
    <button type="submit" disabled={pending} className="inline-flex h-12 w-full items-center justify-center gap-2 rounded-control bg-brand px-6 text-[15px] font-semibold text-brand-fg shadow-[0_10px_24px_-12px_var(--brand)] transition hover:-translate-y-0.5 hover:brightness-110 disabled:opacity-60 sm:w-auto">
      {pending ? <Loader2 size={17} className="animate-spin" /> : icon}
      {label}
    </button>
  );
}

function Notice({ tone, children }: { tone: "ok" | "info" | "warn"; children: ReactNode }) {
  return <p className={cn("rounded-xl border px-4 py-3 text-[13.5px] leading-relaxed", tone === "ok" ? "border-[color-mix(in_srgb,var(--ok)_30%,transparent)] bg-[color-mix(in_srgb,var(--ok)_8%,var(--surface))] text-fg" : tone === "warn" ? "border-[color-mix(in_srgb,var(--warn)_35%,transparent)] bg-[color-mix(in_srgb,var(--warn)_8%,var(--surface))] text-fg" : "border-[color-mix(in_srgb,var(--info)_30%,transparent)] bg-[color-mix(in_srgb,var(--info)_8%,var(--surface))] text-fg")}>{children}</p>;
}

function errorsOf(state: SiteFormState): Record<string, string> {
  return state.errors ?? {};
}

export function LoginForm({ next, notice }: { next?: string; notice?: string }) {
  const { agencia, href, t } = useSite();
  const text = t.account;
  const [wishlist] = useLocalWishlist();
  const [state, action, pending] = useActionState(loginAccount.bind(null, agencia), IDLE);
  const errors = errorsOf(state);

  return (
    <form action={action} className="grid gap-4">
      {notice && <Notice tone="info">{notice}</Notice>}
      <FormAlert message={state.status === "error" ? state.message : undefined} />
      <input type="hidden" name="wishlist" value={JSON.stringify(wishlist)} />
      {next && <input type="hidden" name="next" value={next} />}
      <TextField label={text.email} name="email" type="email" autoComplete="email" error={errors.email} />
      <TextField label={text.password} name="password" revealable autoComplete="current-password" error={errors.password} />
      <div className="flex flex-wrap items-center justify-between gap-3">
        <SubmitButton pending={pending} label={text.login.submit} icon={<LogIn size={17} />} />
        <Link href={href("/cuenta/recuperar")} className="text-[13px] font-semibold text-accent hover:underline">
          {text.login.forgot}
        </Link>
      </div>
    </form>
  );
}

export function RegisterForm() {
  const { agencia, name, t, locale } = useSite();
  const text = t.account.register;
  const docTypes = SITE_DOC_TYPES.map((option) => ({ ...option, label: t.claims.docTypes[option.value] ?? option.label }));
  const [wishlist] = useLocalWishlist();
  const [state, action, pending] = useActionState(registerAccount.bind(null, agencia), IDLE);
  const errors = errorsOf(state);

  return (
    <form action={action} className="grid gap-5">
      <FormAlert message={state.status === "error" ? state.message : undefined} />
      <input type="hidden" name="wishlist" value={JSON.stringify(wishlist)} />
      <Section title={text.you} hint={text.youHint}>
        <TextField label={text.name} name="name" autoComplete="name" error={errors.name} />
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label={t.account.email} name="email" type="email" autoComplete="email" error={errors.email} />
          <TextField label={text.phone} name="phone" type="tel" autoComplete="tel" placeholder="+51 9xx xxx xxx" error={errors.phone} />
        </div>
        <div className="grid gap-4 sm:grid-cols-[1fr_140px_1fr]">
          <SelectField label={text.country} name="country" options={siteCountries(locale)} defaultValue="Perú" error={errors.country} />
          <SelectField label={text.document} name="doc_type" options={docTypes} defaultValue="DNI" error={errors.doc_type} />
          <TextField label={text.docNumber} name="doc_number" autoComplete="off" error={errors.doc_number} />
        </div>
      </Section>
      <Section title={text.passwordTitle} hint={text.passwordHint}>
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label={t.account.password} name="password" revealable autoComplete="new-password" error={errors.password} />
          <TextField label={text.confirm} name="password_confirmation" revealable autoComplete="new-password" />
        </div>
      </Section>
      <div className="grid gap-3">
        <CheckBox
          name="accept"
          error={errors.accept}
          label={
            <>
              {text.acceptBefore} <b className="font-semibold text-fg">{name}</b> {text.acceptAfter}
            </>
          }
        />
        <CheckBox name="newsletter" label={text.newsletter} />
      </div>
      <div>
        <SubmitButton pending={pending} label={text.submit} icon={<UserRound size={17} />} />
      </div>
    </form>
  );
}

export function ForgotForm() {
  const { agencia, href, t } = useSite();
  const text = t.account;
  const [state, action, pending] = useActionState(forgotAccount.bind(null, agencia), IDLE);

  if (state.status === "done") {
    return (
      <Done title={text.checkEmail} action={<Link href={href("/cuenta/ingresar")} className="inline-flex h-11 items-center rounded-control border border-line px-5 text-[14px] font-semibold text-fg transition hover:bg-surface-2">{text.forgot.back}</Link>}>
        <p>{state.message} {text.forgot.doneAfter}</p>
      </Done>
    );
  }

  return (
    <form action={action} className="grid gap-4">
      <FormAlert message={state.status === "error" ? state.message : undefined} />
      <TextField label={text.forgot.email} name="email" type="email" autoComplete="email" error={state.errors?.email} />
      <div>
        <SubmitButton pending={pending} label={text.sendLink} icon={<MailCheck size={17} />} />
      </div>
    </form>
  );
}

export function LookupForm() {
  const { agencia, t } = useSite();
  const text = t.account.lookup;
  const [state, action, pending] = useActionState(lookupOrder.bind(null, agencia), IDLE);
  const errors = errorsOf(state);

  return (
    <form action={action} className="grid gap-4">
      <FormAlert message={state.status === "error" ? state.message : undefined} />
      <TextField label={text.email} name="email" type="email" autoComplete="email" error={errors.email} />
      <TextField label={text.code} name="code" placeholder="WEB-2026-000123 · RES-2026-0456" autoComplete="off" error={errors.code} hint={text.codeHint} />
      <div>
        <SubmitButton pending={pending} label={text.submit} icon={<Search size={17} />} />
      </div>
    </form>
  );
}

export function TripLinkForm() {
  const { agencia, t } = useSite();
  const text = t.account;
  const [state, action, pending] = useActionState(requestTripLink.bind(null, agencia), IDLE);
  const errors = errorsOf(state);

  if (state.status === "done") {
    return (
      <Done title={text.checkEmail}>
        <p>{state.message} {text.trip.doneAfter}</p>
      </Done>
    );
  }

  return (
    <form action={action} className="grid gap-4">
      <FormAlert message={state.status === "error" ? state.message : undefined} />
      <TextField label={text.trip.email} name="email" type="email" autoComplete="email" error={errors.email} />
      <TextField label={text.trip.code} name="code" placeholder="RES-2026-000123" autoComplete="off" error={errors.code} hint={text.trip.codeHint} />
      <div>
        <SubmitButton pending={pending} label={text.sendLink} icon={<MailCheck size={17} />} />
      </div>
    </form>
  );
}

export function UnsubscribeForm({ token }: { token: string }) {
  const { agencia, t } = useSite();
  const [state, action, pending] = useActionState(unsubscribeNewsletter.bind(null, agencia, token), IDLE);

  if (state.status === "done") return <Notice tone="ok">{state.message}</Notice>;

  return (
    <form action={action} className="grid gap-4">
      <FormAlert message={state.status === "error" ? state.message : undefined} />
      <div>
        <SubmitButton pending={pending} label={t.account.unsubscribe} icon={<MailCheck size={17} />} />
      </div>
    </form>
  );
}

export function VerifyNotice({ email }: { email: string }) {
  const { agencia, t } = useSite();
  const text = t.account.verify;
  const [pending, start] = useTransition();
  const [message, setMessage] = useState<string | null>(null);

  return (
    <Notice tone="warn">
      {text.noticeBefore} <b>{email}</b> {text.noticeAfter}{" "}
      {message ?? (
        <button type="button" disabled={pending} onClick={() => start(async () => setMessage((await resendVerification(agencia)).message))} className="font-semibold text-accent hover:underline disabled:opacity-60">
          {pending ? text.sending : text.resend}
        </button>
      )}
    </Notice>
  );
}

const NAV = [
  { path: "/cuenta", key: "reservations", icon: CalendarHeart, exact: true },
  { path: "/cuenta/vouchers", key: "vouchers", icon: Ticket, exact: false },
  { path: "/cuenta/pagos", key: "payments", icon: CreditCard, exact: false },
  { path: "/cuenta/deseos", key: "wishlist", icon: Heart, exact: false },
  { path: "/cuenta/datos", key: "data", icon: UserRound, exact: false },
] as const;

export function AccountNav({ pending }: { pending: number }) {
  const { agencia, href, t } = useSite();
  const pathname = usePathname();
  const [leaving, start] = useTransition();
  const active = (path: string, exact?: boolean) => (exact ? pathname === href(path) || pathname.startsWith(href("/cuenta/reservas")) : pathname.startsWith(href(path)));

  return (
    <nav aria-label={t.account.navAria} className="flex gap-1 overflow-x-auto rounded-card border border-line bg-surface p-1.5 shadow-card lg:flex-col lg:overflow-visible">
      {NAV.map(({ path, key, icon: Icon, exact }) => (
        <Link key={path} href={href(path)} aria-current={active(path, exact) ? "page" : undefined} className={cn("flex h-11 flex-none items-center gap-2.5 rounded-xl px-3.5 text-[14px] font-semibold transition", active(path, exact) ? "bg-brand text-brand-fg" : "text-fg-2 hover:bg-surface-2 hover:text-fg")}>
          <Icon size={17} />
          {t.account.nav[key]}
          {path === "/cuenta/pagos" && pending > 0 && <span className={cn("ml-auto grid h-5 min-w-5 place-items-center rounded-full px-1.5 text-[11px] font-bold", active(path) ? "bg-brand-fg text-brand-ink" : "bg-warn text-white")}>{pending}</span>}
        </Link>
      ))}
      <button type="button" disabled={leaving} onClick={() => start(() => logoutAccount(agencia))} className="flex h-11 flex-none items-center gap-2.5 rounded-xl px-3.5 text-[14px] font-semibold text-fg-3 transition hover:bg-surface-2 hover:text-fg disabled:opacity-60 lg:mt-1 lg:border-t lg:border-line lg:pt-1">
        {leaving ? <Loader2 size={17} className="animate-spin" /> : <LogOut size={17} />}
        {t.account.logout}
      </button>
    </nav>
  );
}

export function ProfileForm({ me }: { me: AccountMe }) {
  const { agencia, t, locale } = useSite();
  const text = t.account.data;
  const [state, action, pending] = useActionState(updateAccount.bind(null, agencia), IDLE);
  const errors = errorsOf(state);

  return (
    <form action={action} className="grid gap-4">
      {state.status === "done" && <Notice tone="ok">{state.message}</Notice>}
      <FormAlert message={state.status === "error" ? state.message : undefined} />
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField label={text.name} value={me.name} readOnly disabled hint={text.nameHint} />
        <TextField label={text.document} value={me.document ?? "—"} readOnly disabled />
        <TextField label={text.email} name="email" type="email" defaultValue={me.email ?? ""} error={errors.email} disabled={me.passenger} />
        <TextField label={text.phone} name="phone" type="tel" defaultValue={me.phone ?? ""} error={errors.phone} disabled={me.passenger} />
        <SelectField label={text.country} name="country" options={siteCountries(locale)} defaultValue={me.country ?? "Perú"} error={errors.country} />
        <TextField label={text.city} name="city" defaultValue={me.city ?? ""} error={errors.city} disabled={me.passenger} />
        <SelectField label={text.locale} name="locale" options={LOCALES} defaultValue={me.locale} />
      </div>
      <CheckBox name="newsletter" defaultChecked={me.newsletter} label={text.newsletter} />
      {!me.passenger && (
        <div>
          <SubmitButton pending={pending} label={text.save} icon={<UserRound size={17} />} />
        </div>
      )}
    </form>
  );
}

export function ArcoForm({ types }: { types: AccountMe["arco_types"] }) {
  const { agencia, t } = useSite();
  const text = t.account.data;
  const [state, action, pending] = useActionState(sendArcoRequest.bind(null, agencia), IDLE);
  const errors = errorsOf(state);

  if (state.status === "done") return <Notice tone="ok">{state.message}</Notice>;

  return (
    <form action={action} className="grid gap-4">
      <FormAlert message={state.status === "error" ? state.message : undefined} />
      <SelectField label={text.right} name="type" options={types.map((type) => ({ value: type.value, label: text.rightOption(type.label, type.days) }))} defaultValue={types[0]?.value} error={errors.type} />
      <TextArea label={text.detail} name="detail" rows={4} error={errors.detail} placeholder={text.detailPlaceholder} />
      <div>
        <SubmitButton pending={pending} label={text.submit} icon={<ReceiptText size={17} />} />
      </div>
    </form>
  );
}

export function WishButton({ slug, signedIn, initial = false, className }: { slug: string; signedIn: boolean; initial?: boolean; className?: string }) {
  const { agencia, t } = useSite();
  const text = t.account.wishlist;
  const router = useRouter();
  const [local, setLocal] = useLocalWishlist();
  const [saved, setSaved] = useState(initial);
  const [pending, start] = useTransition();
  const on = signedIn ? saved : local.includes(slug);

  return (
    <button
      type="button"
      aria-pressed={on}
      aria-label={on ? text.remove : text.add}
      title={on ? text.inList : text.add}
      disabled={pending}
      onClick={() => {
        trackSiteEvent(on ? "remove_from_wishlist" : "add_to_wishlist", { item_id: slug });
        if (!signedIn) {
          setLocal(on ? local.filter((item) => item !== slug) : [...local, slug]);
          return;
        }
        start(async () => {
          const result = await toggleWish(agencia, slug, !on);
          if (result.ok) setSaved(!on);
          router.refresh();
        });
      }}
      className={cn("inline-flex h-11 items-center justify-center gap-2 rounded-control border px-4 text-[13.5px] font-semibold transition hover:-translate-y-0.5 disabled:opacity-60", on ? "border-[color-mix(in_srgb,var(--bad)_35%,transparent)] bg-[color-mix(in_srgb,var(--bad)_8%,var(--surface))] text-bad" : "border-line bg-surface text-fg-2 hover:text-fg", className)}
    >
      <Heart size={16} className={cn("transition-transform", on && "scale-110 fill-current")} />
      {on ? text.saved : text.save}
    </button>
  );
}
