import { CircleAlert } from "lucide-react";

export function BlockedNotice({ text }: { text: string }) {
  return (
    <p role="status" data-testid="blocked-notice" className="flex items-start gap-2 rounded-[12px] bg-warn/10 px-3.5 py-2.5 text-[13px] text-fg-2">
      <CircleAlert size={15} className="mt-0.5 flex-none text-warn" />
      {text}
    </p>
  );
}
