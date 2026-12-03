export type DateParts = { year: number; month: number; day: number };

export type DateLimits = { min?: string | null; max?: string | null; disablePast?: boolean; today: string; isDateDisabled?: (iso: string) => boolean };

const pad = (value: number, size = 2) => String(value).padStart(size, "0");

export function toIso(year: number, month: number, day: number): string {
  return `${pad(year, 4)}-${pad(month)}-${pad(day)}`;
}

export function daysInMonth(year: number, month: number): number {
  return new Date(Date.UTC(year, month, 0)).getUTCDate();
}

export function parseIso(iso: string | null | undefined): DateParts | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso ?? "");
  if (!match) return null;
  const [year, month, day] = [Number(match[1]), Number(match[2]), Number(match[3])];
  if (month < 1 || month > 12 || day < 1 || day > daysInMonth(year, month)) return null;
  return { year, month, day };
}

export function parseTyped(text: string): string | null {
  const value = text.trim();
  if (parseIso(value)) return value;
  const compact = /^(\d{2})(\d{2})(\d{4})$/.exec(value);
  const separated = /^(\d{1,2})[/.\-\s](\d{1,2})[/.\-\s](\d{4})$/.exec(value);
  const match = compact ?? separated;
  if (!match) return null;
  const iso = toIso(Number(match[3]), Number(match[2]), Number(match[1]));
  return parseIso(iso) ? iso : null;
}

export function formatTyped(iso: string | null | undefined): string {
  const parts = parseIso(iso);
  return parts ? `${pad(parts.day)}/${pad(parts.month)}/${pad(parts.year, 4)}` : "";
}

const TYPED_PART_LENGTHS = [2, 2, 4];

export function maskTyped(raw: string): string {
  const clean = raw.replace(/[^\d/.\-\s]/g, "");
  if (/^\d{4}-/.test(clean)) return clean.slice(0, 10);
  const parts = ["", "", ""];
  let index = 0;
  let closed = false;
  for (const char of clean) {
    if (/\d/.test(char)) {
      while (index < 2 && parts[index].length >= TYPED_PART_LENGTHS[index]) index += 1;
      if (parts[index].length >= TYPED_PART_LENGTHS[index]) break;
      parts[index] += char;
      closed = false;
    } else if (parts[index] !== "" && index < 2) {
      index += 1;
      closed = true;
    }
  }
  const text = parts.filter(Boolean).join("/");
  return closed && index <= 2 && parts[index] === "" ? `${text}/` : text;
}

export function addDays(iso: string, amount: number): string {
  const parts = parseIso(iso);
  if (!parts) return iso;
  const date = new Date(Date.UTC(parts.year, parts.month - 1, parts.day + amount));
  return toIso(date.getUTCFullYear(), date.getUTCMonth() + 1, date.getUTCDate());
}

export function addMonths(iso: string, amount: number): string {
  const parts = parseIso(iso);
  if (!parts) return iso;
  const index = parts.year * 12 + (parts.month - 1) + amount;
  const year = Math.floor(index / 12);
  const month = (index % 12) + 1;
  return toIso(year, month, Math.min(parts.day, daysInMonth(year, month)));
}

export function weekdayIndex(iso: string): number {
  const parts = parseIso(iso);
  if (!parts) return 0;
  return (new Date(Date.UTC(parts.year, parts.month - 1, parts.day)).getUTCDay() + 6) % 7;
}

export function monthMatrix(year: number, month: number): { iso: string; inMonth: boolean }[][] {
  const first = toIso(year, month, 1);
  let cursor = addDays(first, -weekdayIndex(first));
  const weeks: { iso: string; inMonth: boolean }[][] = [];
  for (let week = 0; week < 6; week++) {
    const days = [];
    for (let day = 0; day < 7; day++) {
      const parts = parseIso(cursor);
      days.push({ iso: cursor, inMonth: parts?.month === month && parts.year === year });
      cursor = addDays(cursor, 1);
    }
    weeks.push(days);
  }
  return weeks;
}

export function timeSlots(step = 15, keep?: string | null): string[] {
  const slots = Array.from({ length: Math.ceil(1440 / step) }, (_, index) => `${pad(Math.floor((index * step) / 60))}:${pad((index * step) % 60)}`);
  if (keep && /^\d{2}:\d{2}$/.test(keep) && !slots.includes(keep)) return [...slots, keep].sort();
  return slots;
}

export function parseTypedTime(text: string): string | null {
  const value = text.trim().toLowerCase().replace(/\s+/g, "");
  const match = /^(\d{1,2})(?:[:.h]?(\d{2}))?$/.exec(value) ?? /^(\d{1,2})[:.h](\d)$/.exec(value);
  if (!match) return null;
  const hours = Number(match[1]);
  const minutes = Number(match[2] ?? 0);
  if (hours > 23 || minutes > 59) return null;
  return `${pad(hours)}:${pad(minutes)}`;
}

export function maskTypedTime(raw: string): string {
  if (/[:.h]/i.test(raw)) return raw.replace(/[^\d:.h]/gi, "").slice(0, 5);
  const digits = raw.replace(/\D/g, "").slice(0, 4);
  return digits.length > 2 ? `${digits.slice(0, digits.length - 2)}:${digits.slice(-2)}` : digits;
}

export function minutesOf(time: string): number {
  const [hours, minutes] = time.split(":").map(Number);
  return hours * 60 + minutes;
}

export function nearestSlot(slots: string[], time: string): string | null {
  if (slots.length === 0) return null;
  const target = minutesOf(time);
  return slots.reduce((best, slot) => (Math.abs(minutesOf(slot) - target) < Math.abs(minutesOf(best) - target) ? slot : best), slots[0]);
}

export function nowTime(timeZone = "America/Lima"): string {
  return new Date().toLocaleTimeString("en-GB", { timeZone, hour: "2-digit", minute: "2-digit", hourCycle: "h23" });
}

export function splitDateTime(value: string | null | undefined): { date: string | null; time: string | null } {
  const match = /^(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2}))?/.exec(value ?? "");
  if (!match || !parseIso(match[1])) return { date: null, time: null };
  return { date: match[1], time: match[2] ?? null };
}

export function todayIso(timeZone = "America/Lima"): string {
  return new Date().toLocaleDateString("en-CA", { timeZone });
}

export function isDisabledDate(iso: string, limits: DateLimits): boolean {
  if (limits.disablePast && iso < limits.today) return true;
  if (limits.min && iso < limits.min) return true;
  if (limits.max && iso > limits.max) return true;
  return limits.isDateDisabled?.(iso) ?? false;
}
