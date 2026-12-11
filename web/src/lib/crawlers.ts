import type { MetadataRoute } from "next";

export interface CrawlerPolicy {
  allow_ai_training: boolean;
  training_crawlers: string[];
  answer_crawlers: string[];
}

export interface CrawlerSettings extends CrawlerPolicy {
  updated_at: string | null;
}

export const DEFAULT_CRAWLER_POLICY: CrawlerPolicy = {
  allow_ai_training: false,
  training_crawlers: ["GPTBot", "Google-Extended", "CCBot", "anthropic-ai", "ClaudeBot", "Applebot-Extended", "Bytespider", "meta-externalagent"],
  answer_crawlers: ["OAI-SearchBot", "ChatGPT-User", "PerplexityBot", "Claude-SearchBot", "Claude-User"],
};

const PUBLIC_PATHS = ["/", "/software", "/llms.txt", "/llms-full.txt"];

export type CrawlerRule = Extract<MetadataRoute.Robots["rules"], unknown[]>[number];

export function crawlerRules(policy: CrawlerPolicy, privatePaths: string[]): CrawlerRule[] {
  return [
    { userAgent: "*", allow: ["/", "/sitio/", "/software", "/llms.txt", "/llms-full.txt"], disallow: privatePaths },
    { userAgent: policy.answer_crawlers, allow: PUBLIC_PATHS, disallow: privatePaths },
    policy.allow_ai_training ? { userAgent: policy.training_crawlers, allow: PUBLIC_PATHS, disallow: privatePaths } : { userAgent: policy.training_crawlers, allow: ["/llms.txt"], disallow: ["/"] },
  ];
}
