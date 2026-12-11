import type { ReactNode } from "react";
import { type InlineToken, parseInline } from "@/lib/article";
import { cn } from "@/lib/cn";

function render(tokens: InlineToken[], linkClassName: string | undefined): ReactNode[] {
  return tokens.map((token, index) => {
    switch (token.kind) {
      case "text":
        return token.text;
      case "bold":
        return <strong key={index} className="font-semibold text-fg">{render(token.children, linkClassName)}</strong>;
      case "italic":
        return <em key={index}>{render(token.children, linkClassName)}</em>;
      case "link": {
        const external = /^https?:\/\//.test(token.href);
        return (
          <a key={index} href={token.href} className={cn("font-medium underline decoration-1 underline-offset-[3px] transition hover:decoration-2", linkClassName ?? "text-[var(--tint,var(--accent))]")} {...(external ? { target: "_blank", rel: "noopener noreferrer" } : {})}>
            {render(token.children, linkClassName)}
          </a>
        );
      }
    }
  });
}

export function ArticleInline({ text, linkClassName }: { text: string; linkClassName?: string }) {
  return <>{render(parseInline(text), linkClassName)}</>;
}
