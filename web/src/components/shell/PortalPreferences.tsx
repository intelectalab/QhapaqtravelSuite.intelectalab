import type { ReactNode } from "react";
import { PreferencesProvider } from "@/components/shell/Preferences";
import type { Me } from "@/lib/me";
import { NO_PREFERENCES } from "@/lib/preferences";

export function PortalPreferences({ me, preview = false, children }: { me: Me; preview?: boolean; children: ReactNode }) {
  if (preview) return children;
  return (
    <PreferencesProvider key={me.id} userId={me.id} initial={me.preferences ?? NO_PREFERENCES}>
      {children}
    </PreferencesProvider>
  );
}
