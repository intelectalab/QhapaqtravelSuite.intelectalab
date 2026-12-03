import { readableOnWhite, textOn } from "@/lib/contrast";
import type { Branding } from "@/lib/me";

const HEX = /^#[0-9a-f]{6}$/i;

export function BrandStyle({ branding }: { branding?: Branding | null }) {
  if (!branding) return null;
  const brand = HEX.test(branding.brand) ? branding.brand : null;
  const accent = HEX.test(branding.accent) ? branding.accent : null;
  const menu = HEX.test(branding.menu) ? branding.menu : null;
  const shared = brand ? `--brand:${brand};--brand-fg:${textOn(brand)};` : "";
  const light = `${accent ? `--accent:${accent};` : ""}${menu ? `--menu:${menu};` : ""}${brand && readableOnWhite(brand) ? `--brand-ink:${brand};` : ""}`;
  if (!shared && !light) return null;
  return <style>{`html{${shared}}html:not([data-theme="dark"]){${light}}`}</style>;
}
