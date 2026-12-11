import type { Metadata } from "next";
import { MailSenderCard } from "@/features/platform/AccessSettingsCards";
import { OutgoingMailCard } from "@/features/platform/OutgoingMail";
import type { MailSenderOverview, PlatformSettingsOverview } from "@/lib/platform";
import { platformGet } from "@/lib/server/platform";

export const metadata: Metadata = { title: "Correo de salida" };

export default async function CorreoDeSalidaPage() {
  const [data, sender] = await Promise.all([platformGet<PlatformSettingsOverview>("/settings"), platformGet<MailSenderOverview>("/settings/mail-sender")]);

  return (
    <div className="grid gap-5">
      <OutgoingMailCard mail={data.sections.outgoing_mail} version={data.lock_version} index={0} />
      <MailSenderCard data={sender} index={1} />
    </div>
  );
}
