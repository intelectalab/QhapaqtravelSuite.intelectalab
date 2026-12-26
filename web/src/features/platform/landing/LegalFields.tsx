"use client";

import { useState } from "react";
import { ChoiceGroup } from "@/components/ui/ChoiceGroup";
import { DateField } from "@/components/ui/DateField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import type { LegalText } from "@/features/software/content/legal";
import { EMPTY_CONTENT, type CatalogField, type FieldValue, type RowValue } from "@/features/software/content/site-content";
import type { LegalDocumentAdmin } from "@/lib/landing-site";
import { ContentField } from "./SectionFields";

const TOKENS = ["producto", "razon_social"];

const TITLE: CatalogField = { key: "title", label: "Título", type: "text", max: 120, default: "" };

const SUMMARY: CatalogField = { key: "summary", label: "Resumen", type: "long", max: 300, tokens: TOKENS, default: "" };

const SECTIONS: CatalogField = {
  key: "sections",
  label: "Apartados",
  type: "list",
  item: "apartado",
  min: 1,
  max: 40,
  default: [],
  fields: [
    { key: "title", label: "Título del apartado", type: "text", max: 120, default: "" },
    { key: "body", label: "Texto", type: "long", max: 8000, rows: 12, hint: "Cada línea es un párrafo. Empieza con «- » para hacer una lista.", tokens: TOKENS, default: "" },
  ],
};

const ignore = () => undefined;

export function LegalDraftFields({ source, errors }: { source: Pick<LegalText, "title" | "summary" | "sections" | "provisional">; errors: Record<string, string> }) {
  const [values, setValues] = useState<Record<string, FieldValue>>({ title: source.title, summary: source.summary, sections: source.sections.map((section): RowValue => ({ title: section.title, body: section.body })) });
  const [provisional, setProvisional] = useState(source.provisional);

  return (
    <>
      <input type="hidden" name="sections" value={JSON.stringify(values.sections)} />
      {[TITLE, SUMMARY, SECTIONS].map((field) => (
        <ContentField key={field.key} field={field} value={values[field.key]} path={field.key} errors={errors} content={EMPTY_CONTENT} onUploaded={ignore} onChange={(value) => setValues((current) => ({ ...current, [field.key]: value }))} />
      ))}
      <SwitchField label="Texto provisional" name="provisional" checked={provisional} onCheckedChange={setProvisional} hint="Muestra el aviso «pendiente de revisión legal» al inicio de la página. Apágalo cuando tu asesoría legal lo apruebe." />
    </>
  );
}

function plusDays(iso: string, days: number): string {
  const date = new Date(`${iso}T12:00:00Z`);
  date.setUTCDate(date.getUTCDate() + days);
  return date.toISOString().slice(0, 10);
}

export function LegalPublishFields({ item, today, noticeDays, recipients, errors }: { item: LegalDocumentAdmin; today: string; noticeDays: number; recipients: number; errors: Record<string, string> }) {
  const [kind, setKind] = useState("cambio");
  const change = kind === "cambio";
  const minimum = item.key === "terminos" ? plusDays(today, noticeDays) : today;

  return (
    <>
      <ChoiceGroup
        label="Qué publicas"
        name="kind"
        defaultValue={kind}
        onChange={setKind}
        options={[
          { value: "cambio", label: "Cambia condiciones" },
          { value: "correccion", label: "Corrige la forma" },
        ]}
      />
      <TextField label="Versión" name="version" required defaultValue={item.suggested_version} error={errors.version} hint={`La vigente es ${item.current.version}. Usa un número mayor.`} />
      {change && (
        <DateField label="Rige desde" name="effective_on" required clearable={false} today={today} min={minimum} defaultValue={minimum} error={errors.effective_on} hint={item.key === "terminos" ? `Los términos prometen avisar con al menos ${noticeDays} días.` : undefined} />
      )}
      <TextArea label="Qué cambia" name="note" rows={3} required minLength={10} maxLength={500} error={errors.note} hint={change ? "Lo leerán las agencias en el aviso y en la página." : "Queda en el historial de versiones."} />
      <p className="rounded-tile bg-surface-2 px-3.5 py-3 text-[13px] leading-relaxed text-fg-2">
        {change ? `Al publicar, avisamos por correo y en el sistema a los administradores de ${recipients} ${recipients === 1 ? "agencia" : "agencias"}.` : "Rige al momento y no se avisa a las agencias. Úsalo solo si no cambia ninguna condición."} Una versión publicada ya no se puede editar.
      </p>
    </>
  );
}
