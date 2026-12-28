import { CreditCard } from "lucide-react";

export function CardSurchargeNote({ children }: { children: React.ReactNode }) {
  return (
    <p role="status" data-testid="card-surcharge" className="flex items-start gap-2 rounded-2xl bg-[color-mix(in_srgb,var(--info)_8%,var(--surface))] px-3.5 py-3 text-[13px] text-fg-2">
      <CreditCard size={16} className="mt-0.5 flex-none text-fg-3" />
      <span>{children}</span>
    </p>
  );
}
