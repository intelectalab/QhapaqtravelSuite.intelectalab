"use client";

import { ArrowDown, ArrowUp, ChevronDown, Plus, Trash2 } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/ui/Button";
import { photoOf, type CatalogField, type FieldValue, type RowValue, type SiteContent } from "@/features/software/content/site-content";
import { cn } from "@/lib/cn";
import { photoName } from "./PhotoPicker";
import { ContentField } from "./SectionFields";

interface ListFieldProps {
  field: CatalogField;
  value: RowValue[];
  path: string;
  errors: Record<string, string>;
  content: SiteContent;
  onChange: (value: FieldValue) => void;
  onUploaded: (key: string, name: string) => void;
}

const ICON = "grid h-8 w-8 flex-none place-items-center rounded-lg text-fg-3 transition hover:bg-surface-2 hover:text-fg disabled:opacity-30";

export function blankRow(field: CatalogField): RowValue {
  return Object.fromEntries((field.fields ?? []).map((sub) => [sub.key, sub.default as string | number | boolean]));
}

export function rowLabel(field: CatalogField, row: RowValue, index: number, content: SiteContent): string {
  const named = field.fields?.find((sub) => sub.type === "text");
  const photo = field.fields?.find((sub) => sub.type === "photo");
  const name = named ? String(row[named.key] ?? "").trim() : String(row.id ?? (photo ? photoName(content, String(row[photo.key])) : ""));
  return name || `${(field.item ?? "elemento").replace(/^./, (letter) => letter.toUpperCase())} ${index + 1}`;
}

export function ListField({ field, value, path, errors, content, onChange, onUploaded }: ListFieldProps) {
  const [open, setOpen] = useState<number | null>(null);
  const photoKey = field.fields?.find((sub) => sub.type === "photo")?.key;
  const failing = (index: number) => Object.keys(errors).some((key) => key.startsWith(`${path}.${index}.`));
  const full = value.length >= (field.max ?? Infinity);

  const move = (index: number, delta: number) => {
    const next = [...value];
    const [row] = next.splice(index, 1);
    next.splice(index + delta, 0, row);
    onChange(next);
    setOpen(null);
  };

  return (
    <fieldset data-testid={`field:${path}`}>
      <legend className="mb-1.5 text-[13px] font-semibold text-fg">{field.label}</legend>
      <ol className="grid gap-2">
        {value.map((row, index) => {
          const label = rowLabel(field, row, index, content);
          const expanded = open === index || failing(index);
          const photo = photoKey ? photoOf(content, String(row[photoKey])) : null;
          return (
            <li key={index} className={cn("rounded-tile border bg-surface", failing(index) ? "border-bad" : "border-line")}>
              <div className="flex items-center gap-1 py-1.5 pl-2.5 pr-1.5">
                <button type="button" onClick={() => setOpen(expanded ? null : index)} aria-expanded={expanded} className="flex min-h-9 min-w-0 flex-1 items-center gap-2.5 text-left">
                  <ChevronDown size={15} className={cn("flex-none text-fg-3 transition-transform", !expanded && "-rotate-90")} />
                  {photo && <span aria-hidden className="h-8 w-12 flex-none rounded-[6px] bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url("${photo.src}")` }} />}
                  <span className="min-w-0 truncate text-[13px] font-semibold text-fg">{label}</span>
                </button>
                {!field.fixed && (
                  <>
                    <button type="button" disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Subir ${label}`} className={ICON}>
                      <ArrowUp size={15} />
                    </button>
                    <button type="button" disabled={index === value.length - 1} onClick={() => move(index, 1)} aria-label={`Bajar ${label}`} className={ICON}>
                      <ArrowDown size={15} />
                    </button>
                    <button
                      type="button"
                      disabled={value.length <= (field.min ?? 0)}
                      onClick={() => {
                        onChange(value.filter((_, position) => position !== index));
                        setOpen(null);
                      }}
                      aria-label={`Quitar ${label}`}
                      className={cn(ICON, "hover:text-bad")}
                    >
                      <Trash2 size={14} />
                    </button>
                  </>
                )}
              </div>
              {expanded && (
                <div className="grid gap-3.5 border-t border-line px-3.5 pb-4 pt-3.5">
                  {(field.fields ?? []).map((sub) => (
                    <ContentField key={sub.key} field={sub} value={row[sub.key]} path={`${path}.${index}.${sub.key}`} errors={errors} content={content} onUploaded={onUploaded} onChange={(next) => onChange(value.map((current, position) => (position === index ? { ...current, [sub.key]: next as string | number | boolean } : current)))} />
                  ))}
                </div>
              )}
            </li>
          );
        })}
      </ol>
      {!field.fixed && (
        <div className="mt-2.5 flex items-center gap-3">
          <Button
            size="sm"
            icon={<Plus size={14} />}
            disabled={full}
            data-testid={`field:${path}:add`}
            onClick={() => {
              onChange([...value, blankRow(field)]);
              setOpen(value.length);
            }}
          >
            {`Agregar ${field.item ?? "elemento"}`}
          </Button>
          <span className="text-[12px] text-fg-3">
            {value.length} de {field.max}
          </span>
        </div>
      )}
      {errors[path] && <p className="mt-1.5 text-[12.5px] font-semibold text-bad">{errors[path]}</p>}
    </fieldset>
  );
}
