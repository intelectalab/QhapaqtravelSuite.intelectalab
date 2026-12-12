export type ChatRole = "user" | "assistant";

export type ChatIntent = "informacion" | "precios" | "demo" | "ventas" | "persona" | "fuera_de_tema";

export interface ChatTurn {
  role: ChatRole;
  text: string;
}

export interface ChatHandoff {
  open_now: boolean;
  hours: string;
  whatsapp: string | null;
  response_time: string;
}

export type ChatConfig = { available: false } | { available: true; welcome: string; max_messages: number; message_max: number; handoff: ChatHandoff; privacy_href: string };

export interface ChatReply {
  answer: string;
  intent: ChatIntent;
  handoff: boolean;
  remaining: number;
}

export type ChatBlock = { kind: "text"; text: string } | { kind: "list"; items: string[] };

export interface LandingChatSummary {
  enabled: boolean;
  welcome: string;
  max_messages: number;
  per_ip_hour: number;
  whatsapp: string | null;
  sales_email: string | null;
  retention_days: number;
  ai_ready: boolean;
  ai_status: "sin_clave" | "con_error" | "lista";
  status: "activo" | "apagado" | "sin_ia";
  hours: string;
  limits: { max_messages: [number, number]; per_ip_hour: [number, number]; retention_days: [number, number] };
  defaults: { welcome: string; max_messages: number; per_ip_hour: number; retention_days: number };
  updated_at: string | null;
  usage: LandingChatUsage;
}

export interface LandingChatUsage {
  month: string;
  conversations: number;
  questions: number;
  handoffs: number;
  leads: number;
  tokens_in: number;
  tokens_out: number;
  cost_usd: string;
  stored: number;
}

export const QUICK_REPLIES: { label: string; prompt: string; lead?: true }[] = [
  { label: "Ver precios", prompt: "¿Cuánto cuestan los planes y qué incluye cada uno?" },
  { label: "Agendar una demo", prompt: "Quiero agendar una demo.", lead: true },
  { label: "Rutas Libres", prompt: "¿Qué es Rutas Libres y cómo se relaciona con {producto}?" },
  { label: "Facturación SUNAT", prompt: "¿{producto} emite comprobantes electrónicos para SUNAT?" },
  { label: "Cupos y cobros", prompt: "¿Cómo controlo los cupos de mis salidas y los cobros de cada reserva?" },
];

const HIDDEN_PREFIXES = ["/software/suscribirse", "/software/bienvenido"];

export const TRANSCRIPT_MAX = 6000;

export function chatVisible(pathname: string | null): boolean {
  if (!pathname) return false;
  if (HIDDEN_PREFIXES.some((prefix) => pathname === prefix || pathname.startsWith(`${prefix}/`))) return false;
  return pathname === "/" || pathname === "/software" || pathname.startsWith("/software/");
}

export function chatBlocks(text: string): ChatBlock[] {
  const blocks: ChatBlock[] = [];
  for (const raw of text.split(/\r?\n/)) {
    const line = raw.trim();
    if (line === "") continue;
    const item = /^[-•*]\s+(.*)$/.exec(line);
    const last = blocks[blocks.length - 1];
    if (item) {
      if (last?.kind === "list") last.items.push(item[1]);
      else blocks.push({ kind: "list", items: [item[1]] });
    } else {
      blocks.push({ kind: "text", text: line });
    }
  }
  return blocks;
}

export function chatTranscript(turns: ChatTurn[], assistant: string, max = TRANSCRIPT_MAX): string {
  const lines = turns.map((turn) => `${turn.role === "user" ? "Visitante" : assistant}: ${turn.text.replace(/\s+/g, " ").trim()}`);
  let text = lines.join("\n");
  while (text.length > max && lines.length > 1) {
    lines.shift();
    text = lines.join("\n");
  }
  return text.slice(-max);
}

export function whatsappLink(number: string, turns: ChatTurn[], product: string): string {
  const questions = turns.filter((turn) => turn.role === "user").slice(-3).map((turn) => `- ${turn.text.replace(/\s+/g, " ").trim()}`);
  const summary = [`Hola, vengo del chat de ${product}.`, ...(questions.length > 0 ? ["Consulté:", ...questions] : [])].join("\n");
  return `https://wa.me/${number.replace(/\D/g, "")}?text=${encodeURIComponent(summary.slice(0, 900))}`;
}

export function questionsLeft(turns: ChatTurn[], max: number): number {
  return Math.max(0, max - turns.filter((turn) => turn.role === "user").length);
}
