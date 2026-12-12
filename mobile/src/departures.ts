import type { Assignment } from "./types";

export function groupByDeparture(assignments: Assignment[]): Assignment[] {
  const seen = new Set<string>();
  return assignments.filter((assignment) => {
    const code = assignment.departure?.code;
    if (!code) return true;
    if (seen.has(code)) return false;
    seen.add(code);
    return true;
  });
}

export function departurePax(assignment: Assignment): number {
  return assignment.departure ? assignment.departure.passengers : assignment.passengers.length;
}
