export interface PersonNameParts {
  given_names: string | null;
  paternal_surname: string | null;
  maternal_surname: string | null;
}

export const PERSON_NAME_FIELDS = ["given_names", "paternal_surname", "maternal_surname"] as const;

export function guessPersonName(name: string | null | undefined): PersonNameParts {
  const words = (name ?? "").trim().split(/\s+/).filter(Boolean);
  if (words.length <= 1) return { given_names: words[0] ?? null, paternal_surname: null, maternal_surname: null };
  if (words.length === 2) return { given_names: words[0], paternal_surname: words[1], maternal_surname: null };
  return { given_names: words.slice(0, -2).join(" "), paternal_surname: words[words.length - 2], maternal_surname: words[words.length - 1] };
}

export function personNameBody(form: FormData): PersonNameParts {
  const read = (key: string) => {
    const value = form.get(key);
    return typeof value === "string" && value.trim() !== "" ? value.trim() : null;
  };
  return { given_names: read("given_names"), paternal_surname: read("paternal_surname"), maternal_surname: read("maternal_surname") };
}
