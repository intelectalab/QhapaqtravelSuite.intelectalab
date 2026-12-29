export function SubscriptionPerks({ perks }: { perks: { title: string; text: string }[] }) {
  return (
    <dl className="grid gap-x-10 sm:grid-cols-2">
      {perks.map((perk, index) => (
        <div key={index} className="site-lift site-rule border-t border-line py-4">
          <dt className="text-[16px] font-semibold text-title">{perk.title}</dt>
          <dd className="mt-1 text-[15px] leading-[1.55] text-fg-2">{perk.text}</dd>
        </div>
      ))}
    </dl>
  );
}
