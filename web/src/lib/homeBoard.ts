export interface BoardSpec {
  id: string;
  shown: boolean;
}

export function parseBoard(raw: string | null): string[] | null {
  try {
    const value: unknown = JSON.parse(raw ?? "null");
    return Array.isArray(value) ? value.filter((item): item is string => typeof item === "string") : null;
  } catch {
    return null;
  }
}

export const serializeBoard = (value: string[] | null) => JSON.stringify(value);

export function boardOrder(blocks: BoardSpec[], saved: string[] | null): string[] {
  if (saved === null) return blocks.filter((block) => block.shown).map((block) => block.id);
  return [...new Set(saved)].filter((id) => blocks.some((block) => block.id === id));
}

export function moveBlock(order: string[], id: string, step: -1 | 1): string[] {
  const from = order.indexOf(id);
  const to = from + step;
  if (from < 0 || to < 0 || to >= order.length) return order;
  const next = [...order];
  next.splice(from, 1);
  next.splice(to, 0, id);
  return next;
}
