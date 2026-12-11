import { describe, expect, it } from "vitest";
import { crawlerRules, DEFAULT_CRAWLER_POLICY } from "./crawlers";

const PRIVATE = ["/api/", "/plataforma"];

describe("crawlerRules", () => {
  it("cierra el sitio a los rastreadores de entrenamiento por defecto", () => {
    const rules = crawlerRules(DEFAULT_CRAWLER_POLICY, PRIVATE);
    expect(rules[2]).toMatchObject({ userAgent: DEFAULT_CRAWLER_POLICY.training_crawlers, allow: ["/llms.txt"], disallow: ["/"] });
  });

  it("los deja leer las páginas públicas cuando la consola lo permite", () => {
    const rules = crawlerRules({ ...DEFAULT_CRAWLER_POLICY, allow_ai_training: true }, PRIVATE);
    expect(rules[2]).toMatchObject({ allow: ["/", "/software", "/llms.txt", "/llms-full.txt"], disallow: PRIVATE });
  });

  it("los buscadores y los asistentes que responden siguen con las mismas reglas", () => {
    const rules = crawlerRules(DEFAULT_CRAWLER_POLICY, PRIVATE);
    expect(rules[0]).toMatchObject({ userAgent: "*", disallow: PRIVATE });
    expect(rules[1]).toMatchObject({ userAgent: DEFAULT_CRAWLER_POLICY.answer_crawlers, disallow: PRIVATE });
  });
});
