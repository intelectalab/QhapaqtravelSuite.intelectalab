"use client";

import { User } from "lucide-react";
import { TextField } from "@/components/ui/TextField";
import type { PersonNameParts } from "@/lib/person-name";

export function PersonNameFields({ value, autoFocus = false, required = true }: { value?: Partial<PersonNameParts> | null; autoFocus?: boolean; required?: boolean }) {
  return (
    <>
      <TextField label="Nombres" name="given_names" required={required} minLength={2} maxLength={80} autoFocus={autoFocus} defaultValue={value?.given_names ?? undefined} icon={<User size={17} />} placeholder="Como figuran en su documento" />
      <div className="grid grid-cols-2 gap-3">
        <TextField label="Apellido paterno" name="paternal_surname" required={required} minLength={2} maxLength={60} defaultValue={value?.paternal_surname ?? undefined} tip="Si la persona tiene un solo apellido, escríbelo aquí." />
        <TextField label="Apellido materno (opcional)" name="maternal_surname" maxLength={60} defaultValue={value?.maternal_surname ?? undefined} tip="Muchos extranjeros no tienen apellido materno: déjalo vacío. Los manifiestos y vouchers usan los apellidos por separado." />
      </div>
    </>
  );
}
