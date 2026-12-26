import type { ReactNode } from "react";
import { currentProduct } from "@/lib/server/brand";
import { AppShell } from "@/components/shell/AppShell";
import { BrandStyle } from "@/components/shell/BrandStyle";
import { NotFound } from "@/components/shell/NotFound";
import { PreferencesProvider } from "@/components/shell/Preferences";
import { WorkspaceProvider, type WorkspaceInfo } from "@/components/shell/Workspace";
import { NO_PREFERENCES } from "@/lib/preferences";
import { REALMS } from "@/lib/realms";
import { currentPlatformUser } from "@/lib/server/platform";

export async function PlatformWorkspace({ children }: { children?: ReactNode }) {
  const product = await currentProduct();
  const me = await currentPlatformUser();
  const outside = children === undefined;
  const workspace: WorkspaceInfo = {
    navigation: "platform",
    userId: me.id,
    role: "platform",
    account: { name: "Consola de plataforma", detail: product.name, initials: product.initials },
    person: { name: me.name, email: me.email, detail: me.role_label, color: null },
    logoutHref: REALMS.platform.logout,
    counts: {},
    screens: outside ? me.agency_access.screens : me.console_access.screens,
    required: outside ? me.agency_access.required : me.console_access.required,
  };

  return (
    <WorkspaceProvider value={workspace}>
      <BrandStyle branding={me.branding} />
      <PreferencesProvider key={me.id} userId={me.id} initial={me.preferences ?? NO_PREFERENCES} realm="platform">
        <AppShell>{children ?? <NotFound home={me.home} />}</AppShell>
      </PreferencesProvider>
    </WorkspaceProvider>
  );
}
