import { APIError, type CollectionBeforeChangeHook } from 'payload'
import { evaluateSeo, type LexicalState } from '../lib/seo-rules'

type MediaDoc = { alt?: string | null }
type GalleryBlock = { blockType?: string; images?: { image?: string | number | MediaDoc | null }[] }
type Node = { type?: string; fields?: GalleryBlock; children?: unknown[] }

export const seoGuard: CollectionBeforeChangeHook = async ({ data, originalDoc, req }) => {
  const merged = { ...(originalDoc ?? {}), ...data } as Record<string, unknown>
  const meta = (merged.meta ?? {}) as { title?: string; description?: string }

  const altOf = async (ref: unknown): Promise<string | null> => {
    if (!ref) return null
    if (typeof ref === 'object') return (ref as MediaDoc).alt ?? null
    const doc = await req.payload.findByID({ collection: 'media', id: ref as string | number, depth: 0, req, locale: req.locale ?? 'es' }).catch(() => null)
    return (doc as MediaDoc | null)?.alt ?? null
  }

  const content = merged.content as LexicalState
  const galleryAlts: (string | null)[] = []
  const stack: Node[] = content?.root ? [content.root as Node] : []
  while (stack.length) {
    const node = stack.pop() as Node
    if (node.type === 'block' && node.fields?.blockType === 'galeria') for (const img of node.fields.images ?? []) galleryAlts.push(await altOf(img.image))
    for (const child of (node.children ?? []) as Node[]) stack.push(child)
  }

  const result = evaluateSeo({
    title: String(merged.title ?? ''),
    slug: String(merged.slug ?? ''),
    focusKeyword: String(merged.focusKeyword ?? ''),
    content,
    city: merged.city ? String(typeof merged.city === 'object' ? (merged.city as { id: string }).id : merged.city) : null,
    metaTitle: meta.title,
    metaDescription: meta.description,
    heroAlt: await altOf(merged.heroImage),
    galleryAlts,
  })

  data.wordCount = result.words
  data.readingMinutes = result.readingMinutes
  data.seoScore = result.score
  data.seoChecks = result.checks

  const publishing = data._status === 'published'
  const failed = result.checks.filter((check) => check.blocking && !check.ok)
  if (publishing && failed.length) {
    throw new APIError('No se puede publicar: ' + failed.map((check) => `[${check.rule}] ${check.message}`).join(' '), 422, { checks: failed }, true)
  }
  if (publishing && !data.publishedAt) data.publishedAt = new Date().toISOString()
  return data
}
