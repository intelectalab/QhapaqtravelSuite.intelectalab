"use client";

import { Pencil, Plus, Trash2 } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { changeRelation, relateProduct, removeConfigGroup, saveConfigGroup, unrelateProduct, type ProductActionState } from "@/app/(backoffice)/catalogo/productos/actions";
import { RowIcon } from "@/components/table/RowActions";
import { PanelAction } from "@/components/ui/PanelAction";
import { RowsEditor } from "@/components/ui/RowsEditor";
import { SelectField } from "@/components/ui/SelectField";
import { TextField } from "@/components/ui/TextField";
import type { ProductDetail, ProductFormOptions, ProductOverview, RelatedProduct } from "@/lib/catalog";

export const RELATIONS = ["Complementario", "Alternativo", "Upgrade", "Cross-sell", "Upsell"] as const;

const RELATION_HINT: Record<string, string> = {
  Complementario: "Se suma bien a este producto.",
  Alternativo: "Reemplaza a este producto si no hay cupo o fecha.",
  Upgrade: "Versión superior del mismo servicio.",
  "Cross-sell": "Otro producto para ofrecer en la misma venta.",
  Upsell: "Opción de mayor valor para el mismo cliente.",
};

const relationOptions = RELATIONS.map((value) => ({ value, label: value, hint: RELATION_HINT[value] }));

const initial: ProductActionState = { message: null, done: false };

type ProductRef = Pick<ProductDetail, "code" | "lock_version">;

type ConfigGroup = ProductOverview["config_groups"][number];

interface OptionRow {
  label: string;
  price_delta: string;
}

function Hidden({ product, values = {} }: { product: ProductRef; values?: Record<string, string> }) {
  return (
    <>
      <input type="hidden" name="code" value={product.code} />
      <input type="hidden" name="lock_version" value={product.lock_version} />
      {Object.entries(values).map(([name, value]) => (
        <input key={name} type="hidden" name={name} value={value} />
      ))}
    </>
  );
}

export function RelatedAddAction({ product, options, related }: { product: ProductRef; options: ProductFormOptions; related: RelatedProduct[] }) {
  const router = useRouter();
  const taken = new Set([product.code, ...related.map((row) => row.code)]);
  const candidates = options.products.filter((item) => !taken.has(item.code));
  return (
    <PanelAction<ProductActionState>
      label="Relacionar producto"
      icon={<Plus size={15} />}
      size="sm"
      formId={`related-add-${product.code}`}
      title="Relacionar producto"
      description="El producto elegido se sugiere al vender este, en cotizaciones y en el sitio. Un producto archivado no se puede relacionar."
      submitLabel="Relacionar"
      action={relateProduct}
      initial={initial}
      onDone={() => router.refresh()}
    >
      {() => (
        <>
          <Hidden product={product} />
          <SelectField label="Producto" name="related_product_id" searchable options={candidates.map((item) => ({ value: item.code, label: item.name, hint: item.code }))} placeholder="Elegir producto" />
          <SelectField label="Relación" name="relation" options={relationOptions} defaultValue="Complementario" />
        </>
      )}
    </PanelAction>
  );
}

export function RelatedEditAction({ product, row }: { product: ProductRef; row: RelatedProduct }) {
  const router = useRouter();
  return (
    <PanelAction<ProductActionState>
      label="Cambiar relación"
      formId={`related-edit-${product.code}-${row.code}`}
      trigger={(open) => <RowIcon tone="edit" label="Cambiar relación" icon={<Pencil size={15} />} onClick={open} />}
      title="Cambiar relación"
      description={`Cómo se sugiere ${row.name} al vender este producto.`}
      submitLabel="Guardar"
      action={changeRelation}
      initial={initial}
      onDone={() => router.refresh()}
    >
      {() => (
        <>
          <Hidden product={product} values={{ related: row.code }} />
          <SelectField label="Relación" name="relation" options={relationOptions} defaultValue={row.relation} />
        </>
      )}
    </PanelAction>
  );
}

export function RelatedRemoveAction({ product, row }: { product: ProductRef; row: RelatedProduct }) {
  const router = useRouter();
  return (
    <PanelAction<ProductActionState>
      label="Quitar"
      formId={`related-remove-${product.code}-${row.code}`}
      trigger={(open) => <RowIcon tone="delete" label="Quitar relación" icon={<Trash2 size={15} />} onClick={open} />}
      title="Quitar relación"
      description={`${row.name} deja de sugerirse al vender este producto. Ninguno de los dos productos cambia.`}
      submitLabel="Quitar"
      action={unrelateProduct}
      initial={initial}
      onDone={() => router.refresh()}
    >
      {() => <Hidden product={product} values={{ related: row.code }} />}
    </PanelAction>
  );
}

function OptionsEditor({ initialRows }: { initialRows: OptionRow[] }) {
  const [rows, setRows] = useState<OptionRow[]>(initialRows);
  return (
    <>
      <input type="hidden" name="options" value={JSON.stringify(rows)} />
      <RowsEditor
        testId="field:options"
        rows={rows}
        onChange={setRows}
        create={() => ({ label: "", price_delta: "0" })}
        itemLabel="Opción"
        addLabel="Agregar opción"
        max={20}
        render={(row, update, index) => (
          <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_140px]">
            <TextField label="Opción" name={`options.${index}.label`} value={row.label} maxLength={80} placeholder="Habitación doble" onChange={(event) => update({ label: event.target.value })} />
            <TextField label="Ajuste de precio" name={`options.${index}.price_delta`} value={row.price_delta} inputMode="decimal" placeholder="0" hint="Negativo resta." onChange={(event) => update({ price_delta: event.target.value })} />
          </div>
        )}
      />
    </>
  );
}

export function ConfigGroupAction({ product, group }: { product: ProductRef; group?: ConfigGroup }) {
  const router = useRouter();
  const editing = group !== undefined;
  return (
    <PanelAction<ProductActionState>
      label={editing ? "Editar grupo" : "Agregar grupo"}
      icon={editing ? undefined : <Plus size={15} />}
      size="sm"
      formId={`config-group-${product.code}-${group?.id ?? "nuevo"}`}
      trigger={editing ? (open) => <RowIcon tone="edit" label={`Editar ${group.name}`} icon={<Pencil size={15} />} onClick={open} /> : undefined}
      title={editing ? `Editar ${group.name}` : "Agregar grupo de opciones"}
      description="El cliente elige una opción del grupo y su ajuste se suma al precio de la tarifa. Un grupo necesita al menos 2 opciones."
      submitLabel={editing ? "Guardar" : "Agregar"}
      action={saveConfigGroup}
      initial={initial}
      onDone={() => router.refresh()}
    >
      {() => (
        <>
          <Hidden product={product} values={group?.id ? { group: group.id } : {}} />
          <TextField label="Nombre del grupo" name="name" required minLength={2} maxLength={60} defaultValue={group?.name} placeholder="Tipo de habitación" />
          <OptionsEditor initialRows={group ? group.options.map((option) => ({ label: option.label, price_delta: String(option.price_delta) })) : [{ label: "", price_delta: "0" }, { label: "", price_delta: "0" }]} />
        </>
      )}
    </PanelAction>
  );
}

export function ConfigGroupRemoveAction({ product, group }: { product: ProductRef; group: ConfigGroup }) {
  const router = useRouter();
  if (!group.id) return null;
  return (
    <PanelAction<ProductActionState>
      label="Quitar"
      formId={`config-group-remove-${product.code}-${group.id}`}
      trigger={(open) => <RowIcon tone="delete" label={`Quitar ${group.name}`} icon={<Trash2 size={15} />} onClick={open} />}
      title="Quitar grupo de opciones"
      description={`El cliente deja de elegir «${group.name}» y sus ${group.options.length} opciones. Las cotizaciones y reservas ya hechas no cambian.`}
      submitLabel="Quitar"
      action={removeConfigGroup}
      initial={initial}
      onDone={() => router.refresh()}
    >
      {() => <Hidden product={product} values={{ group: group.id ?? "" }} />}
    </PanelAction>
  );
}
