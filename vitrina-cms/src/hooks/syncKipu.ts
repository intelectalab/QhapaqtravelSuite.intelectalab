import { createHmac } from 'node:crypto'
import type { CollectionAfterChangeHook, CollectionAfterDeleteHook, PayloadRequest } from 'payload'
import { pingIndexNow } from '../lib/indexnow'
import { KIPU_API_URL, postUrl } from '../lib/site'

type PostDoc = Record<string, unknown> & { id: string | number; slug?: string; _status?: string; updatedAt?: string }
type KipuEvent = 'published' | 'unpublished' | 'updated' | 'slug_changed' | 'deleted'

const WEBHOOK_PATH = '/api/v1/platform/blog/webhooks/payload'

const citySlug = (value: unknown): string | null => (value && typeof value === 'object' ? ((value as { slug?: string }).slug ?? null) : null)

const httpsOrNull = (value: unknown): string | null => (typeof value === 'string' && value.startsWith('https://') ? value : null)

export function webhookBody(event: KipuEvent, doc: PostDoc): string {
  return JSON.stringify({
    event,
    post: {
      id: String(doc.id),
      slug: doc.slug,
      title: doc.title,
      excerpt: doc.excerpt ?? null,
      focus_keyword: doc.focusKeyword ?? null,
      status: doc._status === 'published' ? 'published' : 'draft',
      word_count: doc.wordCount ?? 0,
      seo_score: doc.seoScore ?? null,
      published_at: doc.publishedAt ?? null,
      canonical_url: httpsOrNull(doc.canonicalUrl) ?? httpsOrNull(postUrl(String(doc.slug ?? ''))),
      noindex: Boolean(doc.noindex),
      city: citySlug(doc.city),
    },
  })
}

async function withCity(req: PayloadRequest, doc: PostDoc): Promise<PostDoc> {
  if (!doc.city || typeof doc.city === 'object') return doc
  const city = await req.payload.findByID({ collection: 'cities', id: doc.city as string | number, depth: 0, req }).catch(() => null)
  return { ...doc, city }
}

async function send(req: PayloadRequest, event: KipuEvent, doc: PostDoc, attempt = 1): Promise<boolean> {
  const secret = process.env.KIPU_WEBHOOK_SECRET
  if (!secret) {
    req.payload.logger.warn({ msg: 'Falta KIPU_WEBHOOK_SECRET: KipuControl no recibió el aviso', event, id: doc.id })
    return false
  }
  const body = webhookBody(event, await withCity(req, doc))
  const timestamp = Math.floor(Date.now() / 1000).toString()
  const signature = createHmac('sha256', secret).update(`${timestamp}.${body}`).digest('hex')
  try {
    const response = await fetch(`${KIPU_API_URL}${WEBHOOK_PATH}`, {
      method: 'POST',
      headers: { accept: 'application/json', 'content-type': 'application/json', 'x-kipu-timestamp': timestamp, 'x-kipu-signature': `sha256=${signature}`, 'idempotency-key': `${doc.id}:${doc.updatedAt}:${event}` },
      body,
      signal: AbortSignal.timeout(5000),
    })
    if (!response.ok) throw new Error(`HTTP ${response.status} ${await response.text().catch(() => '')}`.trim())
    return true
  } catch (err) {
    req.payload.logger.error({ msg: 'KipuControl rechazó o no recibió el aviso del blog', event, id: doc.id, attempt, err: String(err) })
    if (attempt < 3) {
      await new Promise((resolve) => setTimeout(resolve, 500 * 2 ** attempt))
      return send(req, event, doc, attempt + 1)
    }
    return false
  }
}

export const syncKipu: CollectionAfterChangeHook = async ({ doc, previousDoc, req, context }) => {
  if (context.skipKipuSync) return doc
  const wasPublished = previousDoc?._status === 'published'
  const isPublished = doc._status === 'published'
  if (!wasPublished && !isPublished) return doc
  const event: KipuEvent = !isPublished ? 'unpublished' : !wasPublished ? 'published' : previousDoc?.slug !== doc.slug ? 'slug_changed' : 'updated'
  if (await send(req, event, doc as PostDoc)) {
    await req.payload.update({ collection: 'posts', id: doc.id, data: { kipuSyncedAt: new Date().toISOString() }, req, context: { skipKipuSync: true }, depth: 0 })
  }
  if (isPublished) await pingIndexNow([postUrl(String(doc.slug))])
  return doc
}

export const syncKipuDelete: CollectionAfterDeleteHook = async ({ doc, req }) => {
  if ((doc as PostDoc)._status === 'published') await send(req, 'deleted', doc as PostDoc)
  return doc
}
