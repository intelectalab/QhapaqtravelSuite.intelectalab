"use client";

import { AGENCY_HELP, PLATFORM_HELP } from "@/lib/help";
import { HelpButton } from "./HelpButton";

export function PanelHelpButton({ path }: { path: string }) {
  return <HelpButton realm={path.startsWith("/plataforma") ? PLATFORM_HELP : AGENCY_HELP} path={path} label="Ayuda de este panel" />;
}
