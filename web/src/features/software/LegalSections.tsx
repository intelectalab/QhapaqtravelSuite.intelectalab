import { ProductText } from "@/components/shell/BrandMark";
import { slugify } from "@/lib/landing-content";
import { legalBlocks, type LegalSection } from "./content/legal";

export function LegalSections({ sections }: { sections: LegalSection[] }) {
  return sections.map((section, index) => (
    <section key={section.title} id={slugify(section.title)} className="mt-10 scroll-mt-28">
      <h2 className="text-[22px] font-semibold text-fg">
        <span className="mr-2 font-mono text-[16px] text-fg-3">{index + 1}.</span>
        {section.title}
      </h2>
      {legalBlocks(section.body).map((block, position) =>
        block.type === "text" ? (
          <p key={position} className="mt-3 text-[16px] leading-[1.65] text-fg-2">
            <ProductText text={block.text} />
          </p>
        ) : (
          <ul key={position} className="mt-3 grid gap-2">
            {block.items.map((item) => (
              <li key={item} className="relative pl-5 text-[16px] leading-relaxed text-fg-2 before:absolute before:left-0.5 before:top-[0.65em] before:h-1.5 before:w-1.5 before:rounded-full before:bg-t1">
                <ProductText text={item} />
              </li>
            ))}
          </ul>
        ),
      )}
    </section>
  ));
}
