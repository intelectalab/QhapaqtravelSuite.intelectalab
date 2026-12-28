export const colors = {
  bg: "#FAFAFB",
  surface: "#FFFFFF",
  surface2: "#F5F6F8",
  surface3: "#EEF1F6",
  fg: "#16182A",
  fg2: "#4A4E63",
  fg3: "#6B7084",
  line: "#ECEEF2",
  side: "#023577",
  accent: "#023577",
  accent2: "#1B6FC4",
  accentSoft: "#E8EEF6",
  link: "#1B6FC4",
  sun: "#FE7502",
  sunSoft: "#FFF0E3",
  sunFg: "#1B1A14",
  ok: "#12875C",
  okSoft: "#E3F2EC",
  warn: "#96640F",
  warnSoft: "#F8F0E2",
  bad: "#D1324F",
  badSoft: "#FBE9ED",
  info: "#1B6FC4",
  infoSoft: "#E6F0FA",
  action: "#0C6F68",
  white: "#FFFFFF",
} as const;

export type Tone = "ok" | "warn" | "bad" | "info" | "mute" | "sun";

export const tones: Record<Tone, { fg: string; bg: string }> = {
  ok: { fg: colors.ok, bg: colors.okSoft },
  warn: { fg: colors.warn, bg: colors.warnSoft },
  bad: { fg: colors.bad, bg: colors.badSoft },
  info: { fg: colors.info, bg: colors.infoSoft },
  mute: { fg: colors.fg2, bg: colors.surface3 },
  sun: { fg: colors.sunFg, bg: colors.sunSoft },
};

export const radius = { card: 16, control: 12, pill: 999 } as const;

export const space = { xs: 4, sm: 8, md: 12, lg: 16, xl: 24 } as const;

export const font = { title: 22, h2: 17, body: 15, small: 13, tiny: 11.5 } as const;
