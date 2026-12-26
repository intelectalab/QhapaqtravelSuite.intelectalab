"use client";

import { Eye, Pencil, Trash2 } from "lucide-react";
import Link from "next/link";
import { Children, Fragment, isValidElement, useContext, useEffect, type ReactElement, type ReactNode } from "react";
import { ActionMenu } from "@/components/ui/ActionMenu";
import { toast } from "@/components/ui/Toast";
import { cn } from "@/lib/cn";
import { ActionPlaceContext } from "./place";
import { opensRow } from "./rowOpen";

type Tone = "view" | "edit" | "delete" | "neutral";

const TONES: Record<Tone, string> = {
  view: "text-fg-2 hover:text-fg",
  edit: "text-fg-2 hover:text-fg",
  delete: "text-fg-3 hover:text-bad",
  neutral: "text-fg-2 hover:text-fg",
};

const ICONS: Record<Tone, ReactNode> = {
  view: <Eye size={16} />,
  edit: <Pencil size={15} />,
  delete: <Trash2 size={15} />,
  neutral: null,
};

const ICON = "grid h-8 w-8 flex-none place-items-center rounded-[9px] transition-colors";
const MAIN = "inline-flex h-8 flex-none items-center gap-1.5 whitespace-nowrap rounded-[9px] border border-line bg-surface px-3 text-[13px] font-semibold text-fg transition-colors hover:border-accent hover:text-accent";
const ITEM = "flex min-h-9 w-full items-center gap-2.5 whitespace-nowrap rounded-[8px] px-2.5 py-1.5 text-left text-[13.5px] font-medium transition-colors";

interface RowIconProps {
  tone: Tone;
  label: string;
  href?: string;
  onClick?: () => void;
  disabledHint?: string;
  icon?: ReactNode;
  testId?: string;
  status?: string;
  opensRow?: boolean;
  submit?: boolean;
  pending?: boolean;
  notice?: string | null;
  newTab?: boolean;
}

export function RowIcon({ tone, label, href, onClick, disabledHint, icon, testId, status, opensRow: explicit, submit = false, pending = false, notice, newTab = false }: RowIconProps) {
  const place = useContext(ActionPlaceContext);
  useEffect(() => {
    if (notice && !pending && place !== "icon") toast(notice, "bad");
  }, [notice, pending, place]);
  const glyph = icon ?? ICONS[tone];
  const opens = explicit ?? opensRow(tone, label);
  const rowOpen = opens ? "" : undefined;
  const text = place === "main" ? (opens ? "Ver" : label.startsWith("Editar ") ? "Editar" : label) : label;

  if (disabledHint) {
    return (
      <span title={disabledHint} aria-label={`${label}: ${disabledHint}`} data-testid={testId} data-status={status} className={cn("cursor-not-allowed text-fg-3", place === "icon" ? cn(ICON, "opacity-60") : place === "main" ? cn(MAIN, "pointer-events-none opacity-60") : ITEM)}>
        {place !== "main" && <span className="grid w-4 flex-none place-items-center opacity-60">{glyph}</span>}
        {place === "main" && text}
        {place === "menu" && (
          <span className="min-w-0">
            {text}
            <small className="block max-w-[230px] whitespace-normal text-[11.5px] font-normal leading-snug">{disabledHint}</small>
          </span>
        )}
      </span>
    );
  }

  const className = place === "icon" ? cn(ICON, TONES[tone], "hover:bg-surface-2") : place === "main" ? MAIN : cn(ITEM, tone === "delete" ? "text-bad hover:bg-[color-mix(in_srgb,var(--bad)_8%,transparent)]" : "text-fg hover:bg-surface-2");
  const content =
    place === "icon" ? (
      glyph
    ) : (
      <>
        {place === "menu" && <span className={cn("grid w-4 flex-none place-items-center", tone !== "delete" && "text-fg-3")}>{glyph}</span>}
        {text}
      </>
    );
  if (href) {
    return (
      <Link href={href} target={newTab ? "_blank" : undefined} rel={newTab ? "noreferrer" : undefined} prefetch={newTab ? false : undefined} aria-label={label} title={place === "icon" ? label : undefined} data-testid={testId} data-row-open={rowOpen} className={className}>
        {content}
      </Link>
    );
  }
  return (
    <button type={submit ? "submit" : "button"} onClick={onClick} disabled={pending} aria-label={label} title={place === "icon" ? (notice ?? label) : undefined} data-testid={testId} data-status={status} data-row-open={rowOpen} className={className}>
      {content}
    </button>
  );
}

function flatten(children: ReactNode): ReactNode[] {
  return Children.toArray(children).flatMap((child) => (isValidElement<{ children?: ReactNode }>(child) && child.type === Fragment ? flatten(child.props.children) : [child]));
}

const isIcon = (node: ReactNode): node is ReactElement<RowIconProps> => isValidElement(node) && node.type === RowIcon;

function mainIndex(items: ReactNode[]): number {
  const view = items.findIndex((item) => isIcon(item) && !item.props.disabledHint && (item.props.opensRow ?? opensRow(item.props.tone, item.props.label)));
  if (view >= 0) return view;
  const usable = items.findIndex((item) => !isIcon(item) || (!item.props.disabledHint && item.props.tone !== "delete"));
  return usable >= 0 ? usable : 0;
}

export function RowActions({ children, main }: { children?: ReactNode; main?: ReactNode }) {
  const items = flatten(children);
  const chosen = main ? -1 : mainIndex(items);
  const first = main || items[chosen];
  const rest = items.filter((_, index) => index !== chosen);
  if (!first) return null;

  return (
    <div data-row-ignore="" className="ml-auto flex items-center justify-end gap-1">
      <ActionPlaceContext value="main">
        <span data-row-main="" className="contents">{first}</span>
      </ActionPlaceContext>
      {rest.length > 0 && (
        <ActionMenu testId="row-more">
          <ActionPlaceContext value="menu">
            {rest.map((item, index) => (
              <Fragment key={isValidElement(item) && item.key ? item.key : index}>{item}</Fragment>
            ))}
          </ActionPlaceContext>
        </ActionMenu>
      )}
    </div>
  );
}

export function MoreActions({ children, label = "Más" }: { children: ReactNode; label?: string }) {
  return (
    <ActionMenu label={label} testId="more-actions">
      <ActionPlaceContext value="menu">{children}</ActionPlaceContext>
    </ActionMenu>
  );
}
