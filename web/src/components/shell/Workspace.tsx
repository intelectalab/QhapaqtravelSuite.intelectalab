"use client";

import { createContext, useContext, useMemo, type ReactNode } from "react";
import { NAV_GROUPS, type NavGroup } from "@/config/navigation";
import { PLATFORM_NAV_GROUPS } from "@/config/platformNavigation";
import { firstAllowedBelow, isAllowed, lockedFeature, requiredPermissions, upcomingFeature, type LockedFeature, type UpcomingFeature } from "@/lib/access";
import type { NavCounts } from "@/lib/dashboard";

export type NavigationId = "agency" | "platform";

export interface WorkspaceInfo {
  navigation: NavigationId;
  userId: string;
  role: string;
  account: { name: string; detail: string | null; initials: string };
  person: { name: string; email: string; detail: string; color: string | null };
  logoutHref: string;
  counts: NavCounts;
  screens: Record<string, boolean> | null;
  required?: Record<string, string[]> | null;
  locked?: Record<string, LockedFeature | null> | null;
  upcoming?: Record<string, UpcomingFeature> | null;
}

export interface Workspace extends WorkspaceInfo {
  groups: NavGroup[];
  searchHint: string;
  allows: (path: string) => boolean;
  requiredFor: (path: string) => string[];
  lockedFor: (path: string) => LockedFeature | null;
  upcomingFor: (path: string) => UpcomingFeature | null;
}

const NAVIGATIONS: Record<NavigationId, { groups: NavGroup[]; searchHint: string }> = {
  agency: { groups: NAV_GROUPS, searchHint: "Busca clientes, cotizaciones, reservas o ayuda" },
  platform: { groups: PLATFORM_NAV_GROUPS, searchHint: "Busca agencias, facturas, planes, cupones o pantallas" },
};

const WorkspaceContext = createContext<Workspace | null>(null);

export function WorkspaceProvider({ value, children }: { value: WorkspaceInfo; children: ReactNode }) {
  const workspace = useMemo(() => {
    const base = NAVIGATIONS[value.navigation];
    const allows = (path: string) => isAllowed(value.screens, path);
    const groups = base.groups
      .map((group) => ({ ...group, screens: group.screens.flatMap((screen) => (allows(screen.href) ? [screen] : [firstAllowedBelow(value.screens, screen.href)].flatMap((href) => (href ? [{ ...screen, href }] : [])))) }))
      .filter((group) => group.screens.length > 0);
    const lockedFor = (path: string) => lockedFeature(value.locked, path);
    const upcomingFor = (path: string) => upcomingFeature(value.upcoming, path);
    const requiredFor = (path: string) => requiredPermissions(value.required, path);
    return { ...value, ...base, groups, allows, lockedFor, upcomingFor, requiredFor };
  }, [value]);
  return <WorkspaceContext.Provider value={workspace}>{children}</WorkspaceContext.Provider>;
}

export function useOptionalWorkspace(): Workspace | null {
  return useContext(WorkspaceContext);
}

export function useWorkspace(): Workspace {
  const workspace = useContext(WorkspaceContext);
  if (!workspace) throw new Error("useWorkspace debe usarse dentro de WorkspaceProvider");
  return workspace;
}
