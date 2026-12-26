import source from "./legal.json";

export type LegalKey = "terminos" | "privacidad";

export interface LegalSection {
  title: string;
  body: string;
}

export interface LegalText {
  title: string;
  summary: string;
  version: string;
  provisional: boolean;
  effective_on: string;
  sections: LegalSection[];
}

export interface LegalUpcoming {
  version: string;
  effective_on: string;
  note: string;
}

export interface PublishedLegal extends LegalText {
  is_current: boolean;
  current_version: string;
  upcoming: LegalUpcoming | null;
}

export type LegalStatus = Record<LegalKey, Pick<LegalText, "version" | "effective_on" | "provisional">>;

export type LegalBlock = { type: "text"; text: string } | { type: "list"; items: string[] };

export const LEGAL_PAGES: { key: LegalKey; href: string; label: string }[] = [
  { key: "terminos", href: "/software/legal/terminos", label: "Términos del servicio" },
  { key: "privacidad", href: "/software/legal/privacidad", label: "Política de privacidad" },
];

export const legalHref = (key: LegalKey, version?: string) => `/software/legal/${key}${version ? `?version=${encodeURIComponent(version)}` : ""}`;

const LONG_DATE = new Intl.DateTimeFormat("es-PE", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" });

export const legalDate = (iso: string) => LONG_DATE.format(new Date(`${iso}T12:00:00Z`));

const ORIGINALS: Record<LegalKey, LegalText> = source;

export const originalLegal = (key: LegalKey): PublishedLegal => ({ ...ORIGINALS[key], is_current: true, current_version: ORIGINALS[key].version, upcoming: null });

export const ORIGINAL_STATUS: LegalStatus = ORIGINALS;

export function legalBlocks(body: string): LegalBlock[] {
  const blocks: LegalBlock[] = [];
  let open = false;
  for (const raw of body.split("\n")) {
    const line = raw.trim();
    if (line === "") {
      open = false;
      continue;
    }
    if (!line.startsWith("- ")) {
      blocks.push({ type: "text", text: line });
      open = false;
      continue;
    }
    const last = blocks.at(-1);
    if (open && last?.type === "list") last.items.push(line.slice(2).trim());
    else blocks.push({ type: "list", items: [line.slice(2).trim()] });
    open = true;
  }
  return blocks;
}
