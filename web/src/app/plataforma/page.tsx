import { redirect } from "next/navigation";
import { REALMS } from "@/lib/realms";
import { currentPlatformUser } from "@/lib/server/platform";
import { sessionToken } from "@/lib/server/session";

export default async function PlatformIndex() {
  if (!(await sessionToken("platform"))) redirect(REALMS.platform.home);
  redirect((await currentPlatformUser()).home);
}
