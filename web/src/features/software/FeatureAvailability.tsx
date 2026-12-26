import type { PlansCatalog } from "@/lib/software";

export function FeatureAvailability({ catalog }: { catalog: PlansCatalog }) {
  const addons = new Map(catalog.addons.map((addon) => [addon.code, addon]));

  return (
    <div className="gap-x-12 md:columns-2">
      {catalog.features.map((group) => (
        <section key={group.group} className="mb-8 break-inside-avoid">
          <h3 className="border-b-2 border-t1 pb-2 text-[16px] text-title">{group.group}</h3>
          <dl className="text-[15px]">
            {group.items.map((feature) => {
              const first = catalog.plans.find((plan) => feature.values[plan.code]);
              const addon = feature.addon ? addons.get(feature.addon) : undefined;
              const extra = !first && addon && catalog.plans.some((plan) => addon.plans[plan.code]?.status !== "unavailable");
              return (
                <div key={feature.key} className="flex justify-between gap-6 border-b border-line py-2.5">
                  <dt className="text-fg-2">{feature.label}</dt>
                  <dd className="flex-none text-fg">{first ? (first.rank === 1 ? "Todos los planes" : `Desde ${first.name}`) : extra ? "Adicional" : null}</dd>
                </div>
              );
            })}
          </dl>
        </section>
      ))}
    </div>
  );
}
