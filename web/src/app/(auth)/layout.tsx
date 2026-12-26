import { AuthFrame } from "@/components/shell/AuthFrame";
import { getLandingSite } from "@/features/software/content/server";
import { TitleLines } from "@/features/software/content/TitleLines";

export default async function AuthLayout({ children }: LayoutProps<"/">) {
  const panel = (await getLandingSite()).section("ingreso", "panel");
  return (
    <AuthFrame photos={[panel.photo("foto_1"), panel.photo("foto_2"), panel.photo("foto_3")]} headline={<TitleLines lines={panel.lines("titulo")} />} description={panel.text("texto")} points={panel.rows<{ title: string; text: string }>("puntos")}>
      {children}
    </AuthFrame>
  );
}
