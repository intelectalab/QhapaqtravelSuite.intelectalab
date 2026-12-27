import { Building2, DatabaseBackup, Globe, Inbox, Layers, LayoutDashboard, LayoutTemplate, LifeBuoy, Network, Newspaper, Palette, Plug, ReceiptText, Settings2, ShieldCheck, Ticket, TrendingUp, UsersRound } from "lucide-react";
import type { NavGroup } from "./navigation";

export const PLATFORM_NAV_GROUPS: NavGroup[] = [
  {
    id: "negocio",
    label: "Negocio",
    icon: Building2,
    screens: [
      { href: "/plataforma/inicio", label: "Inicio", icon: LayoutDashboard },
      { href: "/plataforma/agencias", label: "Agencias", icon: Building2 },
      { href: "/plataforma/solicitudes", label: "Solicitudes de demo", icon: Inbox },
      { href: "/plataforma/planes", label: "Planes", icon: Layers },
      { href: "/plataforma/plantillas", label: "Plantillas web", icon: LayoutTemplate },
      { href: "/plataforma/facturacion", label: "Facturación", icon: ReceiptText },
      { href: "/plataforma/marketing-vitrina", label: "Marketing de la vitrina", icon: TrendingUp },
      { href: "/plataforma/pases", label: "Pases 30 días y add-ons", icon: Ticket },
      { href: "/plataforma/vitrina", label: "Vitrina", icon: Globe },
      { href: "/plataforma/marketplace", label: "Mercado entre agencias", icon: Network },
      { href: "/plataforma/blog", label: "Blog", icon: Newspaper },
    ],
  },
  {
    id: "operacion",
    label: "Operación",
    icon: ShieldCheck,
    screens: [
      { href: "/plataforma/integraciones", label: "Integraciones y tareas", icon: Plug },
      { href: "/plataforma/respaldos", label: "Respaldos", icon: DatabaseBackup },
      { href: "/plataforma/auditoria", label: "Auditoría", icon: ShieldCheck },
    ],
  },
  {
    id: "ajustes",
    label: "Administración",
    icon: Settings2,
    screens: [
      { href: "/plataforma/configuracion", label: "Configuración", icon: Settings2 },
      { href: "/plataforma/usuarios", label: "Usuarios de la consola", icon: UsersRound },
      { href: "/plataforma/personalizacion", label: "Personalización", icon: Palette },
      { href: "/plataforma/ayuda", label: "Centro de ayuda", icon: LifeBuoy },
    ],
  },
];
