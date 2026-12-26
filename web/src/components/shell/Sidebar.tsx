"use client";

import { useProduct } from "@/components/shell/BrandMark";
import * as DropdownMenu from "@radix-ui/react-dropdown-menu";
import { ChevronDown, ChevronsUpDown, Lock, LogOut, PanelLeftClose, PanelLeftOpen, Pin, Plus, UserRound } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState } from "react";
import { groupFor, HOME_HREF, isUnder, screenFor, type NavGroup, type Screen } from "@/config/navigation";
import { cn } from "@/lib/cn";
import { initials, shortName } from "@/lib/format";
import type { NavCounts } from "@/lib/dashboard";
import { menuPatch } from "@/lib/preferences";
import { DEFAULT_MENU_PREFS, menuHrefs, roleMenu, toggleScreen, type MenuPrefs, type RoleMenu } from "@/lib/roleMenu";
import { useStoredValue } from "@/lib/useStoredValue";
import { BrandMark } from "./BrandMark";
import { useOptionalPreferences } from "./Preferences";
import { ToolPicker } from "./ToolPicker";
import { useWorkspace } from "./Workspace";

const parseOpen = (raw: string | null): string[] => {
  try {
    const value = JSON.parse(raw ?? "null");
    return Array.isArray(value) ? value : ["general"];
  } catch {
    return ["general"];
  }
};
const serializeOpen = (value: string[]) => JSON.stringify(value);

const groupCount = (group: NavGroup, counts: NavCounts) => group.screens.reduce((total, screen) => total + (screen.countKey ? counts[screen.countKey] ?? 0 : 0), 0);

interface SidebarProps {
  collapsed: boolean;
  onToggle: () => void;
  onExpand?: () => void;
  onNavigate?: () => void;
  tagged?: boolean;
}

export const navKey = (href: string) => href.replace(/^\/+|\/+$/g, "").replaceAll("/", "-");

export function Sidebar({ collapsed, onToggle, onExpand, onNavigate, tagged = true }: SidebarProps) {
  const product = useProduct();
  const pathname = usePathname();
  const { groups, account, navigation, role, lockedFor } = useWorkspace();
  const preferences = useOptionalPreferences();
  const prefs = preferences?.value.menu ?? DEFAULT_MENU_PREFS;
  const setPrefs = (next: MenuPrefs) => preferences?.save(menuPatch(next));
  const [picking, setPicking] = useState(false);
  const own = navigation === "agency" ? roleMenu(role, groups, prefs, (href) => lockedFor(href) !== null) : null;
  const menu = prefs.full ? null : own;
  const activeGroup = groupFor(pathname, groups);
  const activeHref = screenFor(pathname, groups)?.href;
  const [openGroups, setOpenGroups] = useStoredValue(`kipucontrol-menu-groups:${navigation}`, parseOpen, serializeOpen);
  const [dismissed, setDismissed] = useState<string | null>(null);
  const isOpen = (id: string) => openGroups.includes(id) || (activeGroup?.id === id && dismissed !== `${id}:${pathname}`);

  const toggleGroup = (id: string) => {
    if (isOpen(id)) {
      setOpenGroups(openGroups.filter((item) => item !== id));
      if (activeGroup?.id === id) setDismissed(`${id}:${pathname}`);
      return;
    }
    if (dismissed === `${id}:${pathname}`) setDismissed(null);
    setOpenGroups([...openGroups, id]);
  };
  const openFromRail = (id: string) => {
    if (!openGroups.includes(id)) setOpenGroups([...openGroups, id]);
    onExpand?.();
  };

  return (
    <aside className={cn("relative flex h-full flex-col overflow-hidden bg-menu text-white/70 transition-[width] duration-200", collapsed ? "w-[76px]" : "w-[264px]")}>
      <div className="brand-band h-2 flex-none" />

      <div className={cn("flex flex-none items-center gap-2.5", collapsed ? "flex-col px-0 pb-3.5 pt-4" : "px-4 pb-4 pl-[18px] pt-[18px]")}>
        <span className="flex-none">
          <BrandMark size={34} />
        </span>
        {!collapsed && (
          <span className="min-w-0 leading-tight">
            <b className="block text-base font-bold tracking-tight text-white">{product.name}</b>
          </span>
        )}
        <button
          type="button"
          onClick={onToggle}
          aria-label={collapsed ? "Mostrar menú" : "Plegar menú"}
          title={collapsed ? "Mostrar menú" : "Plegar menú"}
          className={cn(
            "grid h-[30px] w-[30px] flex-none place-items-center rounded-lg border transition",
            collapsed ? "border-transparent bg-t2 text-t2-fg hover:brightness-105" : "ml-auto border-white/10 bg-white/[0.07] text-white/75 hover:text-white",
          )}
        >
          {collapsed ? <PanelLeftOpen size={17} /> : <PanelLeftClose size={17} />}
        </button>
      </div>

      <div className={cn("mb-3 flex flex-none items-center gap-2.5 rounded-xl text-left", collapsed ? "mx-auto p-1.5" : "mx-3.5 border border-white/[0.07] bg-white/[0.06] p-2.5")} title={collapsed ? account.name : undefined}>
        <span className="grid h-7 w-7 flex-none place-items-center rounded-lg bg-t2 text-[11px] font-bold text-t2-fg">{account.initials}</span>
        {!collapsed && (
          <span className="min-w-0 flex-1">
            <b className="block truncate text-[13px] font-semibold text-white">{account.name}</b>
            {account.detail && <span className="block truncate text-[11.5px] text-white/50">{account.detail}</span>}
          </span>
        )}
      </div>

      <nav className={cn("scroll-thin flex flex-1 flex-col overflow-y-auto pb-3", collapsed ? "items-center gap-1 px-0" : "px-2.5")} aria-label="Menú principal">
        {menu ? (
          <DailyMenu menu={menu} groups={groups} collapsed={collapsed} activeHref={activeHref} onNavigate={onNavigate} tagged={tagged} onMore={() => setPicking(true)} onPin={(href) => setPrefs(toggleScreen(prefs, href, false))} />
        ) : (
          groups.map((group) =>
            collapsed ? (
              <RailItem key={group.id} group={group} active={activeGroup?.id === group.id} onClick={() => openFromRail(group.id)} />
            ) : (
              <GroupBlock
                key={group.id}
                group={group}
                open={isOpen(group.id)}
                active={activeGroup?.id === group.id}
                onToggle={() => toggleGroup(group.id)}
                activeHref={activeHref}
                onNavigate={onNavigate}
                tagged={tagged}
              />
            ),
          )
        )}
        {own && !menu && !collapsed && (
          <button type="button" onClick={() => setPrefs({ ...prefs, full: false })} data-testid={tagged ? "menu-daily" : undefined} className="mt-2 rounded-[10px] px-3 py-2.5 text-left text-[13px] font-semibold text-white/80 underline decoration-white/40 underline-offset-4 hover:text-white">
            Volver a mi menú de cada día
          </button>
        )}
      </nav>

      <SidebarUserMenu collapsed={collapsed} tagged={tagged} />
      {menu && (
        <ToolPicker
          open={picking}
          onOpenChange={setPicking}
          groups={groups}
          shown={menuHrefs(menu)}
          changed={prefs.added.length > 0 || prefs.removed.length > 0}
          onToggle={(href, shown) => setPrefs(toggleScreen(prefs, href, shown))}
          onReset={() => setPrefs(DEFAULT_MENU_PREFS)}
          onFull={() => {
            setPicking(false);
            setPrefs({ ...prefs, full: true });
          }}
          onNavigate={onNavigate}
        />
      )}
    </aside>
  );
}

const HELP_HREFS = ["/flujo", "/ayuda"];

function MenuHeading({ children }: { children: string }) {
  return <p className="px-3 pb-1 pt-4 text-[12px] font-semibold text-white/55">{children}</p>;
}

function DailyMenu({ menu, groups, collapsed, activeHref, onNavigate, tagged, onMore, onPin }: { menu: RoleMenu; groups: NavGroup[]; collapsed: boolean; activeHref?: string; onNavigate?: () => void; tagged: boolean; onMore: () => void; onPin: (href: string) => void }) {
  const all = groups.flatMap((group) => group.screens);
  const home = all.find((screen) => screen.href === HOME_HREF);
  const help = HELP_HREFS.flatMap((href) => all.find((screen) => isUnder(screen.href, href)) ?? []);
  const listed = [HOME_HREF, ...menuHrefs(menu), ...help.map((screen) => screen.href)];
  const visiting = activeHref && !listed.includes(activeHref) ? all.find((screen) => screen.href === activeHref) : undefined;

  if (collapsed) {
    return (
      <>
        {[...(home ? [home] : []), ...menu.sections.flatMap((section) => section.screens), ...menu.added, ...(visiting ? [visiting] : [])].map((screen) => (
          <RailLink key={screen.href} screen={screen} active={screen.href === activeHref} tagged={tagged} />
        ))}
        <button type="button" onClick={onMore} title="Más herramientas" aria-label="Más herramientas" className="grid h-11 w-[46px] flex-none place-items-center rounded-[10px] text-white/70 transition hover:bg-white/[0.05] hover:text-white">
          <Plus size={20} />
        </button>
        {help.map((screen) => (
          <RailLink key={screen.href} screen={screen} active={screen.href === activeHref} tagged={tagged} />
        ))}
      </>
    );
  }

  const link = (screen: Screen) => <ScreenLink key={screen.href} screen={screen} active={screen.href === activeHref} onNavigate={onNavigate} tagged={tagged} />;
  return (
    <>
      {home && link({ ...home, label: "Inicio" })}
      {visiting && (
        <div>
          <MenuHeading>Estás viendo</MenuHeading>
          {link(visiting)}
          <button type="button" onClick={() => onPin(visiting.href)} className="flex items-center gap-2 px-3 py-1.5 text-[12.5px] font-semibold text-white/75 hover:text-white">
            <Pin size={13} />
            Dejarla en mi menú
          </button>
        </div>
      )}
      {menu.sections.map((section) => (
        <div key={section.title}>
          <MenuHeading>{section.title}</MenuHeading>
          {section.screens.map(link)}
        </div>
      ))}
      {menu.added.length > 0 && (
        <div>
          <MenuHeading>Agregadas por ti</MenuHeading>
          {menu.added.map(link)}
        </div>
      )}
      <button type="button" onClick={onMore} data-testid={tagged ? "menu-more" : undefined} className="mt-4 flex items-center gap-3 rounded-[10px] border border-white/20 px-3 py-2.5 text-left text-[13.5px] font-semibold text-white transition hover:bg-white/[0.07]">
        <Plus size={17} className="flex-none text-t2" />
        Más herramientas
      </button>
      <div className="mt-auto">
        <MenuHeading>Ayuda y guías</MenuHeading>
        {help.map(link)}
      </div>
    </>
  );
}

function RailLink({ screen, active, tagged }: { screen: Screen; active: boolean; tagged: boolean }) {
  const { counts } = useWorkspace();
  const count = screen.countKey ? counts[screen.countKey] ?? 0 : 0;
  return (
    <Link href={screen.href} title={screen.label} aria-label={screen.label} aria-current={active ? "page" : undefined} data-testid={tagged ? `nav-item:${navKey(screen.href)}` : undefined} className={cn("relative grid h-11 w-[46px] flex-none place-items-center rounded-[10px] transition", active ? "bg-white/10 text-white" : "text-white/60 hover:bg-white/[0.05] hover:text-white")}>
      <screen.icon size={19} strokeWidth={1.8} className={active ? "text-t2" : undefined} />
      {count > 0 && <span className="absolute right-2 top-2 h-[7px] w-[7px] rounded-full border-2 border-menu bg-brand" />}
    </Link>
  );
}

function SidebarUserMenu({ collapsed, tagged }: { collapsed: boolean; tagged: boolean }) {
  const { person, logoutHref, navigation } = useWorkspace();
  return <ShellUserMenu collapsed={collapsed} tagged={tagged} person={person} logoutHref={logoutHref} account={navigation === "agency" ? { href: "/cuenta", label: "Mi cuenta y mi agencia" } : null} />;
}

export function ShellUserMenu({ collapsed, tagged, person, logoutHref, account }: { collapsed: boolean; tagged: boolean; person: { name: string; email: string; detail: string; color: string | null }; logoutHref: string; account: { href: string; label: string } | null }) {
  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger data-testid={tagged ? "user-menu" : undefined} className={cn("relative flex flex-none items-center gap-2.5 border-t border-white/[0.08] py-3.5 text-left outline-none transition hover:bg-white/[0.04]", collapsed ? "justify-center" : "px-[18px]")}>
        <span className="relative grid h-8 w-8 flex-none place-items-center rounded-full text-xs font-semibold text-white" style={{ background: person.color ?? "var(--t4)" }}>
          {initials(person.name)}
        </span>
        {!collapsed && (
          <>
            <span className="relative min-w-0 flex-1">
              <b className="block truncate text-[13px] text-white">{shortName(person.name)}</b>
              <span className="text-xs text-white/50">{person.detail}</span>
            </span>
            <ChevronsUpDown size={15} className="relative text-white/45" />
          </>
        )}
      </DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content side="top" align="start" sideOffset={8} className="z-50 w-60 rounded-[14px] border border-line bg-surface p-1.5 text-fg shadow-[0_18px_40px_-16px_rgb(14_17_32/0.35)] animate-in">
          <div className="px-2.5 pb-2 pt-1.5">
            <b className="block truncate text-[13.5px] font-semibold">{person.name}</b>
            <span className="block truncate text-xs text-fg-3">{person.email}</span>
          </div>
          <DropdownMenu.Separator className="my-1 h-px bg-line" />
          {account && (
            <DropdownMenu.Item asChild>
              <Link href={account.href} data-testid="user-menu-account" className="flex items-center gap-2.5 rounded-[10px] px-2.5 py-2 text-[13.5px] font-medium outline-none data-[highlighted]:bg-surface-2">
                <UserRound size={16} className="text-fg-3" />
                {account.label}
              </Link>
            </DropdownMenu.Item>
          )}
          <DropdownMenu.Item asChild>
            <Link href={logoutHref} prefetch={false} data-testid="user-menu-logout" className="flex items-center gap-2.5 rounded-[10px] px-2.5 py-2 text-[13.5px] font-medium outline-none data-[highlighted]:bg-surface-2">
              <LogOut size={16} className="text-fg-3" />
              Cerrar sesión
            </Link>
          </DropdownMenu.Item>
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  );
}

function RailItem({ group, active, onClick }: { group: NavGroup; active: boolean; onClick: () => void }) {
  const Icon = group.icon;
  const count = groupCount(group, useWorkspace().counts);
  return (
    <button
      type="button"
      onClick={onClick}
      title={group.label}
      aria-label={group.label}
      className={cn("relative grid h-11 w-[46px] flex-none place-items-center rounded-[10px] transition", active ? "bg-white/10 text-white" : "text-white/55 hover:bg-white/[0.05] hover:text-white")}
    >
      {active && <span className="absolute -left-[15px] bottom-2 top-2 w-[3px] rounded-r bg-t2" />}
      <Icon size={19} strokeWidth={1.8} className={active ? "text-t2" : undefined} />
      {count > 0 && <span className="absolute right-2 top-2 h-[7px] w-[7px] rounded-full border-2 border-menu bg-brand" />}
    </button>
  );
}

function GroupBlock({ group, open, active, onToggle, activeHref, onNavigate, tagged }: { group: NavGroup; open: boolean; active: boolean; onToggle: () => void; activeHref?: string; onNavigate?: () => void; tagged: boolean }) {
  const count = groupCount(group, useWorkspace().counts);
  const current = active && !open;
  const screen = current ? group.screens.find((item) => item.href === activeHref) : undefined;
  return (
    <div className="mb-0.5">
      <button
        type="button"
        onClick={onToggle}
        aria-expanded={open}
        aria-current={current ? "page" : undefined}
        className={cn("relative flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-[12.5px] font-semibold transition", current ? "bg-white/10 text-white" : "text-white/65 hover:text-white")}
      >
        {current && <span className="absolute -left-2.5 bottom-1.5 top-1.5 w-[3px] rounded-r bg-t2" />}
        <span className="min-w-0 flex-1 truncate">
          {group.label}
          {screen && <span className="block truncate text-[11.5px] font-medium text-white/80">{screen.label}</span>}
        </span>
        {!open && count > 0 && <span className="grid h-[18px] min-w-[18px] place-items-center rounded-full bg-brand px-1.5 text-[10.5px] font-semibold text-brand-fg">{count}</span>}
        <ChevronDown size={14} className={cn("flex-none transition-transform", !open && "-rotate-90")} />
      </button>
      {open && (
        <div className="mb-2 flex flex-col gap-0.5 animate-in">
          {group.screens.map((screen) => (
            <ScreenLink key={screen.href} screen={screen} active={screen.href === activeHref} onNavigate={onNavigate} tagged={tagged} />
          ))}
        </div>
      )}
    </div>
  );
}

function ScreenLink({ screen, active, onNavigate, tagged }: { screen: Screen; active: boolean; onNavigate?: () => void; tagged: boolean }) {
  const Icon = screen.icon;
  const { counts, lockedFor, upcomingFor } = useWorkspace();
  const locked = lockedFor(screen.href);
  const upcoming = locked ? null : upcomingFor(screen.href);
  const count = !locked && !upcoming && screen.countKey ? counts[screen.countKey] ?? 0 : 0;
  return (
    <Link
      href={screen.href}
      onClick={onNavigate}
      data-testid={tagged ? `nav-item:${navKey(screen.href)}` : undefined}
      aria-current={active ? "page" : undefined}
      className={cn("relative flex items-center gap-3 rounded-[10px] px-3 py-[8px] text-[13.5px] font-medium transition", active ? "bg-white/10 text-white" : "hover:bg-white/[0.05] hover:text-white")}
    >
      {active && <span className="absolute -left-2.5 bottom-2 top-2 w-[3px] rounded-r bg-t2" />}
      <Icon size={17} strokeWidth={1.8} className={cn("flex-none", active ? "text-t2" : "text-white/50")} />
      <span className={cn("truncate", (locked || upcoming) && "text-white/55")}>{screen.label}</span>
      {upcoming && (
        <span
          data-testid={tagged ? `nav-upcoming:${navKey(screen.href)}` : undefined}
          className="ml-auto flex-none rounded-full border border-white/15 px-1.5 py-px text-[10.5px] font-semibold text-white/55"
          title={upcoming.message}
        >
          Próximamente
        </span>
      )}
      {locked && (
        <span className="ml-auto flex-none text-white/40" title={`${locked.label} no está incluido en tu plan`} aria-label="No incluido en tu plan">
          <Lock size={13} strokeWidth={2} />
        </span>
      )}
      {count > 0 && <span className="ml-auto grid h-5 min-w-5 place-items-center rounded-full bg-brand px-1.5 text-[11px] font-semibold text-brand-fg">{count}</span>}
    </Link>
  );
}
