import type { AreaContent } from "../ModuleAreas";

export function ToolIndex({ areas }: { areas: AreaContent[] }) {
  return (
    <dl className="grid gap-x-10 sm:grid-cols-2 lg:grid-cols-3">
      {areas.map((area) => (
        <div key={area.id} className="site-lift site-rule border-t border-line py-4">
          <dt className="text-[16px] font-semibold text-title">{area.title}</dt>
          <dd className="mt-1 text-[15px] leading-[1.55] text-fg-2">{area.pitch}</dd>
        </div>
      ))}
    </dl>
  );
}
