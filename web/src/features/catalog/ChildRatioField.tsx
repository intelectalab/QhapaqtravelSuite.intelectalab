"use client";

import { Baby, UserRound } from "lucide-react";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import { childRatioExample, type ChildRatio } from "@/lib/child-ratio";

interface ChildRatioFieldProps {
  value: ChildRatio;
  onChange: (next: ChildRatio) => void;
  names?: { enabled: string; adults: string; children: string };
  errors?: { adults?: string; children?: string };
}

const DEFAULT_NAMES = { enabled: "child_ratio.enabled", adults: "child_ratio.adults", children: "child_ratio.children" };

const count = (raw: string) => {
  const parsed = Number.parseInt(raw, 10);
  return Number.isNaN(parsed) ? 1 : Math.min(10, Math.max(1, parsed));
};

export function ChildRatioField({ value, onChange, names = DEFAULT_NAMES, errors }: ChildRatioFieldProps) {
  return (
    <div data-testid="child-ratio" className="space-y-3 rounded-2xl border border-line bg-surface-2/60 p-4">
      <SwitchField
        name={names.enabled}
        label="Exigir adultos según la cantidad de niños"
        hint="Por seguridad del grupo: la reserva pide un mínimo de adultos por cada cierto número de niños."
        checked={value.enabled}
        onCheckedChange={(enabled) => onChange({ ...value, enabled })}
        testId="field:child_ratio.enabled"
      />
      {value.enabled && (
        <>
          <div className="grid grid-cols-[1fr_auto_1fr] items-end gap-3">
            <TextField label="Mínimo de adultos" name={names.adults} type="number" min={1} max={10} required icon={<UserRound size={15} />} value={value.adults} error={errors?.adults} onChange={(event) => onChange({ ...value, adults: count(event.target.value) })} data-testid="field:child_ratio.adults" />
            <span className="pb-2.5 text-[13px] font-medium text-fg-3">por cada</span>
            <TextField label="Niños" name={names.children} type="number" min={1} max={10} required icon={<Baby size={15} />} value={value.children} error={errors?.children} onChange={(event) => onChange({ ...value, children: count(event.target.value) })} data-testid="field:child_ratio.children" />
          </div>
          <p data-testid="child-ratio-example" className="rounded-xl bg-surface px-3 py-2 text-[12.5px] text-fg-2">{childRatioExample(value)}</p>
        </>
      )}
    </div>
  );
}
