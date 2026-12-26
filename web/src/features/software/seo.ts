import type { ProductBrand } from "@/lib/brand";
import type { PlansCatalog } from "@/lib/software";
import type { FaqItem } from "./Faq";

type Node = Record<string, unknown>;

export function organizationNode(origin: string, product: ProductBrand, description: string): Node {
  return {
    "@context": "https://schema.org",
    "@type": "Organization",
    "@id": `${origin}#kipucontrol`,
    name: product.name,
    legalName: product.legal_name,
    url: origin,
    logo: `${origin}/marca/kipucontrol-horizontal.png`,
    description,
    areaServed: "PE",
  };
}

export function softwareNode(origin: string, catalog: PlansCatalog, product: ProductBrand, description: string): Node {
  return {
    "@context": "https://schema.org",
    "@type": "SoftwareApplication",
    name: product.name,
    applicationCategory: "BusinessApplication",
    operatingSystem: "Web, Android, iOS",
    url: origin,
    description,
    publisher: { "@id": `${origin}#kipucontrol` },
    offers: catalog.plans.map((plan) => ({
      "@type": "Offer",
      name: `Plan ${plan.name}`,
      price: plan.price_month.toFixed(2),
      priceCurrency: plan.currency,
      url: `${origin}/software/planes`,
      priceSpecification: { "@type": "UnitPriceSpecification", price: plan.price_month.toFixed(2), priceCurrency: plan.currency, unitText: "MES", valueAddedTaxIncluded: false },
      ...(plan.trial_days > 0 ? { eligibleDuration: { "@type": "QuantitativeValue", value: plan.trial_days, unitCode: "DAY" } } : {}),
    })),
  };
}

export function faqPageNode(items: FaqItem[]): Node | null {
  if (items.length === 0) return null;
  return {
    "@context": "https://schema.org",
    "@type": "FAQPage",
    mainEntity: items.map((item) => ({ "@type": "Question", name: item.question, acceptedAnswer: { "@type": "Answer", text: item.answer } })),
  };
}

export function softwareNodes(origin: string, catalog: PlansCatalog | null, faq: FaqItem[], product: ProductBrand, description: string): Node[] {
  return [organizationNode(origin, product, description), ...(catalog ? [softwareNode(origin, catalog, product, description)] : []), ...[faqPageNode(faq)].filter((node): node is Node => node !== null)];
}
