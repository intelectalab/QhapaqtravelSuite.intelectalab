import { getPayload, type Payload } from 'payload'
import config from '@payload-config'
import { block, fromPlainText, root } from '../lib/lexical'
import { SEO_LIMITS } from '../lib/seo-rules'
import { KIPU_API_URL } from '../lib/site'

type NativePost = { slug: string; title: string; excerpt: string; body: string | null; city: string | null; focus_keyword: string; author: string | null; tours?: { slug: string }[] }

const CITY_NAMES: Record<string, string> = { lima: 'Lima', cusco: 'Cusco', arequipa: 'Arequipa', puno: 'Puno' }

async function kipu<T>(path: string): Promise<T> {
  const response = await fetch(`${KIPU_API_URL}/api/v1/showcase${path}`, { headers: { accept: 'application/json' } })
  if (!response.ok) throw new Error(`KipuControl respondió ${response.status} en ${path}`)
  return ((await response.json()) as { data: T }).data
}

async function findOrCreate(payload: Payload, collection: 'cities' | 'authors' | 'categories', slug: string, data: Record<string, unknown>): Promise<string | number> {
  const found = await payload.find({ collection, where: { slug: { equals: slug } }, limit: 1, depth: 0 })
  if (found.docs[0]) return found.docs[0].id
  const created = await payload.create({ collection, data: { slug, ...data } as never })
  return created.id
}

const clip = (value: string, max: number): string => (value.length > max ? value.slice(0, max - 1).trimEnd() + '…' : value)

const slugOf = (value: string): string =>
  value
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '')

async function run(): Promise<void> {
  const payload = await getPayload({ config })
  const summaries = await kipu<NativePost[]>('/posts')
  const category = await findOrCreate(payload, 'categories', 'guias', { name: 'Guías de viaje' })
  let imported = 0
  let skipped = 0

  for (const summary of summaries) {
    const exists = await payload.find({ collection: 'posts', where: { slug: { equals: summary.slug } }, limit: 1, depth: 0, draft: true })
    if (exists.docs[0]) {
      skipped++
      continue
    }
    const post = await kipu<NativePost>(`/posts/${encodeURIComponent(summary.slug)}`)
    const authorName = post.author ?? 'Equipo Rutas Libres'
    const author = await findOrCreate(payload, 'authors', slugOf(authorName), { name: authorName })
    const city = post.city ? await findOrCreate(payload, 'cities', post.city, { name: CITY_NAMES[post.city] ?? post.city }) : undefined
    const tours = (post.tours ?? []).map((tour) => ({ slug: tour.slug }))
    const children = fromPlainText(post.body ?? '')
    if (tours.length) children.push(block({ blockType: 'toursRecomendados', heading: 'Tours recomendados', tours, layout: 'grid' }))

    await payload.create({
      collection: 'posts',
      draft: true,
      data: {
        _status: 'draft',
        title: post.title,
        slug: post.slug,
        excerpt: clip(post.excerpt, 220),
        focusKeyword: post.focus_keyword || post.title,
        content: root(children.length ? children : fromPlainText(post.excerpt)),
        author,
        categories: [category],
        city,
        meta: { title: clip(post.title, SEO_LIMITS.metaTitle.max), description: clip(post.excerpt, SEO_LIMITS.metaDescription.max) },
      } as never,
    })
    imported++
    payload.logger.info(`Importado como borrador: /blog/${post.slug}`)
  }

  payload.logger.info(`Listo: ${imported} artículos importados como borrador y ${skipped} que ya estaban en Payload.`)
  process.exit(0)
}

await run()
