"use client";

import { useState } from "react";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { CharCount } from "@/features/admin/site/SiteControls";
import { SITE_CATALOG, storedValue, fieldPath, type CatalogField, type CatalogPage, type CatalogSection, type FieldValue, type RowValue, type SiteContent } from "@/features/software/content/site-content";
import { ListField } from "./ListField";
import { PhotoPicker } from "./PhotoPicker";

export interface FieldProps {
  field: CatalogField;
  value: FieldValue;
  path: string;
  errors: Record<string, string>;
  content: SiteContent;
  onChange: (value: FieldValue) => void;
  onUploaded: (key: string, name: string) => void;
}

function TextHint({ field, value }: { field: CatalogField; value: string }) {
  return (
    <span className="grid gap-1">
      <span className="flex justify-between gap-3">
        <span>{field.hint ?? (field.type === "title" ? "Cada línea se respeta en pantallas grandes." : "")}</span>
        <CharCount value={value} max={field.max ?? 0} />
      </span>
      {field.tokens && (
        <span>
          Datos automáticos:{" "}
          {field.tokens.map((token, index) => (
            <span key={token} title={SITE_CATALOG.tokens[token]}>
              {index > 0 && ", "}
              <code className="font-mono text-[11.5px] text-fg-2">{`{${token}}`}</code> {SITE_CATALOG.tokens[token]?.toLowerCase()}
            </span>
          ))}
          .
        </span>
      )}
    </span>
  );
}

export function ContentField({ field, value, path, errors, content, onChange, onUploaded }: FieldProps) {
  const error = errors[path];
  if (field.type === "list") return <ListField field={field} value={value as RowValue[]} path={path} errors={errors} content={content} onChange={onChange} onUploaded={onUploaded} />;
  if (field.type === "photo") return <PhotoPicker label={field.label} hint={field.hint} value={String(value)} content={content} optional={field.optional} error={error} testId={`field:${path}`} onChange={onChange} onUploaded={onUploaded} />;
  if (field.type === "switch") return <SwitchField label={field.label} name={path} checked={value === true} onCheckedChange={onChange} hint={field.hint} />;
  if (field.type === "number") return <TextField label={field.label} name={path} type="number" min={field.min} max={field.max} required value={String(value)} error={error} hint={field.hint ?? `De ${field.min} a ${field.max}`} onChange={(event) => onChange(event.target.value === "" ? "" : Number(event.target.value))} />;
  const text = String(value);
  const common = { label: field.label, name: path, value: text, maxLength: field.max, error, required: field.fallback !== "", hint: <TextHint field={field} value={text} /> };
  return field.type === "text" ? <TextField {...common} onChange={(event) => onChange(event.target.value)} /> : <TextArea {...common} rows={field.rows ?? (field.type === "title" ? 2 : 3)} onChange={(event) => onChange(event.target.value)} />;
}

export function SectionFields({ page, section, content, errors }: { page: CatalogPage; section: CatalogSection; content: SiteContent; errors: Record<string, string> }) {
  const [values, setValues] = useState<Record<string, FieldValue>>(() => Object.fromEntries(section.fields.map((field) => [field.key, storedValue(content, fieldPath(page.key, section.key, field.key), field)])));
  const [uploaded, setUploaded] = useState<SiteContent["library"]>({});
  const available = { ...content, library: { ...content.library, ...uploaded } };

  return (
    <>
      <input type="hidden" name="values" value={JSON.stringify(values)} />
      {section.fields.map((field) => (
        <ContentField
          key={field.key}
          field={field}
          value={values[field.key]}
          path={`values.${field.key}`}
          errors={errors}
          content={available}
          onChange={(value) => setValues((current) => ({ ...current, [field.key]: value }))}
          onUploaded={(key, name) => setUploaded((current) => ({ ...current, [key]: { name, alt: "" } }))}
        />
      ))}
    </>
  );
}
