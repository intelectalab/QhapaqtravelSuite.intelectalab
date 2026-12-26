import { Card } from "@/components/ui/Card";
import { RouteTabs } from "@/components/ui/RouteTabs";

export function HelpTabs({ active }: { active: "/flujo" | "/ayuda" }) {
  return (
    <Card padded={false} className="mb-5 overflow-hidden">
      <RouteTabs
        active={active}
        tabs={[
          { href: "/flujo", label: "Cómo trabaja tu agencia" },
          { href: "/ayuda", label: "Guías y respuestas" },
        ]}
      />
    </Card>
  );
}
