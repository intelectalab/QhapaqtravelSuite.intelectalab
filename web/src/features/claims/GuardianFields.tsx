import { FieldError } from "@/components/ui/FieldError";
import { SelectField } from "@/components/ui/SelectField";
import { TextField } from "@/components/ui/TextField";
import { GUARDIAN_DOC_TYPES, GUARDIAN_RELATIONS } from "@/lib/claims";

export interface GuardianText {
  name: string;
  document: string;
  number: string;
  relation: string;
  relations: Record<string, string>;
  docTypes?: Record<string, string>;
}

const SPANISH: GuardianText = { name: "Nombre del padre, madre o apoderado", document: "Documento", number: "Número", relation: "Relación con el menor", relations: {} };

export function GuardianFields({ errors = {}, text = SPANISH }: { errors?: Record<string, string | undefined>; text?: GuardianText }) {
  const docTypes = GUARDIAN_DOC_TYPES.map((option) => ({ ...option, label: text.docTypes?.[option.value] ?? option.label }));
  const relations = GUARDIAN_RELATIONS.map((option) => ({ ...option, label: text.relations[option.value] ?? option.label }));
  return (
    <div className="grid gap-3 rounded-xl bg-surface-2 p-3.5 sm:grid-cols-2 animate-[rise-in_320ms_cubic-bezier(0.22,1,0.36,1)_backwards]">
      <div className="sm:col-span-2">
        <TextField label={text.name} name="guardian_name" required minLength={5} maxLength={150} />
        <FieldError name="guardian_name" message={errors.guardian_name} />
      </div>
      <div className="grid grid-cols-[130px_1fr] gap-2">
        <SelectField label={text.document} name="guardian_doc_type" options={docTypes} defaultValue="DNI" />
        <div>
          <TextField label={text.number} name="guardian_doc_number" required maxLength={15} />
          <FieldError name="guardian_doc_number" message={errors.guardian_doc_number} />
        </div>
      </div>
      <div>
        <SelectField label={text.relation} name="guardian_relation" options={relations} defaultValue="Madre" />
        <FieldError name="guardian_relation" message={errors.guardian_relation} />
      </div>
    </div>
  );
}
